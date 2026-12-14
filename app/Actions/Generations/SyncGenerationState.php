<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Data\ProviderGeneration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class SyncGenerationState
{
    public function __construct(
        private SettleGeneration $settleGeneration,
        private FailGeneration $failGeneration,
    ) {}

    public function execute(Generation $generation, ProviderGeneration $providerGeneration): Generation
    {
        if ($providerGeneration->status === GenerationStatus::Succeeded) {
            return $this->settleGeneration->execute($generation, $providerGeneration);
        }

        if ($providerGeneration->status === GenerationStatus::Failed) {
            return $this->failGeneration->execute(
                generation: $generation,
                errorCode: $providerGeneration->errorCode ?? 'generation_failed',
                errorMessage: $providerGeneration->errorMessage ?? 'The generation failed at Pixelforge.',
                providerGeneration: $providerGeneration,
            );
        }

        return DB::transaction(function () use ($generation, $providerGeneration): Generation {
            User::query()
                ->whereKey($generation->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedGeneration = Generation::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $changed = false;

            if ($lockedGeneration->provider_id === null) {
                $lockedGeneration->provider_id = $providerGeneration->id;
                $changed = true;
            }

            if ($lockedGeneration->submitted_at === null) {
                $lockedGeneration->submitted_at = $providerGeneration->createdAt ?? CarbonImmutable::now('UTC');
                $changed = true;
            }

            if (! $lockedGeneration->status->isTerminal()) {
                $lockedGeneration->rates_snapshot = $providerGeneration->rates->toArray();
                $changed = true;

                if ($lockedGeneration->status->canTransitionTo($providerGeneration->status)) {
                    $lockedGeneration->status = $providerGeneration->status;
                }

                if ($providerGeneration->startedAt !== null && $lockedGeneration->started_at === null) {
                    $lockedGeneration->started_at = $providerGeneration->startedAt;
                }
            }

            if ($changed) {
                $lockedGeneration->save();
            }

            return $lockedGeneration;
        });
    }
}
