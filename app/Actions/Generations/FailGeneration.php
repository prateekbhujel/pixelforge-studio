<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Data\ProviderGeneration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class FailGeneration
{
    public function execute(
        Generation $generation,
        string $errorCode,
        string $errorMessage,
        ?ProviderGeneration $providerGeneration = null,
    ): Generation {
        return DB::transaction(function () use ($generation, $errorCode, $errorMessage, $providerGeneration): Generation {
            $lockedUser = User::query()
                ->whereKey($generation->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedGeneration = Generation::query()
                ->whereKey($generation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGeneration->status->isTerminal()) {
                return $lockedGeneration;
            }

            $nowUtc = CarbonImmutable::now('UTC');
            $refundAmount = $lockedGeneration->held_cost_nanodollars;
            $newBalance = $lockedUser->balance_nanodollars + $refundAmount;
            $lockedUser->balance_nanodollars = $newBalance;
            $lockedUser->save();

            CreditLedgerEntry::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => $lockedGeneration->id,
                'type' => LedgerEntryType::GenerationRefund,
                'amount_nanodollars' => $refundAmount,
                'balance_after_nanodollars' => $newBalance,
                'idempotency_key' => "generation:{$lockedGeneration->id}:refund",
                'description' => "Full hold refund for failed generation ({$errorCode})",
                'metadata' => [
                    'error_code' => $errorCode,
                ],
                'created_at' => $nowUtc,
            ]);

            if ($providerGeneration !== null) {
                $lockedGeneration->provider_id = $providerGeneration->id;
                $lockedGeneration->rates_snapshot = $providerGeneration->rates->toArray();
                $lockedGeneration->started_at = $providerGeneration->startedAt ?? $lockedGeneration->started_at;
                $lockedGeneration->submitted_at = $lockedGeneration->submitted_at ?? $providerGeneration->createdAt;
            }

            $lockedGeneration->status = GenerationStatus::Failed;
            $lockedGeneration->provider_cost_nanodollars = 0;
            $lockedGeneration->billed_cost_nanodollars = 0;
            $lockedGeneration->error_code = $errorCode;
            $lockedGeneration->error_message = $errorMessage;
            $lockedGeneration->completed_at = ($providerGeneration?->completedAt ?? $nowUtc)->utc();
            $lockedGeneration->settled_at = $nowUtc;
            $lockedGeneration->save();

            return $lockedGeneration;
        });
    }
}
