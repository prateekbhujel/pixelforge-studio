<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Generations\FailGeneration;
use App\Actions\Generations\SyncGenerationState;
use App\Models\Generation;
use App\Services\Pixelforge\Exceptions\PixelforgeApiException;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class SubmitGenerationJob implements ShouldQueue
{
    use Queueable;

    public const int MAX_BACKOFF_SECONDS = 60;

    public int $tries = 5;

    public int $maxExceptions = 5;

    public function __construct(
        public readonly string $generationId,
    ) {}

    public function handle(
        PixelforgeClient $client,
        SyncGenerationState $syncGenerationState,
        FailGeneration $failGeneration,
    ): void {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null || $generation->status->isTerminal() || $generation->provider_id !== null) {
            return;
        }

        try {
            $providerGeneration = $client->createGeneration(
                prompt: $generation->prompt,
                size: $generation->size,
                quality: $generation->quality,
                referenceImages: $generation->reference_images,
                metadata: ['local_generation_id' => $generation->id],
                idempotencyKey: $generation->request_idempotency_key,
            );
        } catch (PixelforgeApiException $exception) {
            if ($exception->isRetryable() && $this->attempts() < $this->tries) {
                $this->release($this->calculateBackoffSeconds($exception->retryAfterSeconds));

                return;
            }

            $failGeneration->execute(
                generation: $generation,
                errorCode: $exception->errorCode,
                errorMessage: $exception->getMessage(),
            );

            return;
        }

        $syncGenerationState->execute($generation, $providerGeneration);
    }

    public function failed(?Throwable $exception): void
    {
        $generation = Generation::query()->find($this->generationId);
        if ($generation === null || $generation->status->isTerminal()) {
            return;
        }

        app(FailGeneration::class)->execute(
            generation: $generation,
            errorCode: 'submission_failed',
            errorMessage: $exception?->getMessage() ?: 'Could not submit generation to Pixelforge after repeated attempts.',
        );
    }

    public function calculateBackoffSeconds(?int $retryAfterSeconds): int
    {
        $exponential = min(self::MAX_BACKOFF_SECONDS, 2 ** max(1, $this->attempts()));
        $requested = $retryAfterSeconds !== null ? max(1, $retryAfterSeconds) : 0;

        return min(self::MAX_BACKOFF_SECONDS, max($requested, $exponential));
    }
}
