<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Generations\FailGeneration;
use App\Actions\Generations\SyncGenerationState;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Services\Pixelforge\Exceptions\PixelforgeApiException;
use App\Services\Pixelforge\PixelforgeClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class PollStaleGenerationsCommand extends Command
{
    protected $signature = 'pixelforge:poll-stale {--seconds= : Override stale threshold in seconds}';

    protected $description = 'Poll Pixelforge for generations stuck in non-terminal states beyond the stale threshold';

    public function handle(
        PixelforgeClient $client,
        SyncGenerationState $syncGenerationState,
        FailGeneration $failGeneration,
    ): int {
        $secondsOption = $this->option('seconds');
        $staleSeconds = is_numeric($secondsOption)
            ? max(1, (int) $secondsOption)
            : max(1, (int) config('services.pixelforge.stale_generation_seconds', 90));

        $cutoff = CarbonImmutable::now('UTC')->subSeconds($staleSeconds);

        $staleGenerations = Generation::query()
            ->whereIn('status', [
                GenerationStatus::PendingSubmission->value,
                GenerationStatus::Queued->value,
                GenerationStatus::Processing->value,
            ])
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('updated_at')
            ->limit(100)
            ->get();

        $reconciled = 0;
        $redispatched = 0;
        $errors = 0;

        foreach ($staleGenerations as $generation) {
            if ($generation->provider_id === null) {
                if ($generation->created_at !== null && $generation->created_at->lessThan(CarbonImmutable::now('UTC')->subMinutes(15))) {
                    $failGeneration->execute(
                        generation: $generation,
                        errorCode: 'submission_timeout',
                        errorMessage: 'Generation timed out before Pixelforge accepted the submission.',
                    );
                    $reconciled++;
                } else {
                    SubmitGenerationJob::dispatch($generation->id);
                    $redispatched++;
                }

                continue;
            }

            try {
                $providerGeneration = $client->getGeneration($generation->provider_id);
                $syncGenerationState->execute($generation, $providerGeneration);
                $reconciled++;
            } catch (PixelforgeApiException $exception) {
                if ($exception->isNotFound()) {
                    $failGeneration->execute(
                        generation: $generation,
                        errorCode: 'provider_not_found',
                        errorMessage: 'Generation was not found on Pixelforge during reconciliation.',
                    );
                    $reconciled++;

                    continue;
                }

                $errors++;
                $this->warn("Failed to poll generation {$generation->id} ({$generation->provider_id}): {$exception->getMessage()}");
            }
        }

        $this->info("Polled {$staleGenerations->count()} stale generations: {$reconciled} reconciled, {$redispatched} redispatched, {$errors} errors.");

        return self::SUCCESS;
    }
}
