<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Services\Pixelforge\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class SettleGeneration
{
    public function __construct(
        private PricingService $pricing,
    ) {}

    public function execute(Generation $generation, ProviderGeneration $providerGeneration): Generation
    {
        if ($providerGeneration->usage === null) {
            throw new InvalidArgumentException('Cannot settle a succeeded generation without token usage.');
        }

        $usage = $providerGeneration->usage;
        $rates = $providerGeneration->rates;

        return DB::transaction(function () use ($generation, $providerGeneration, $usage, $rates): Generation {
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

            $providerCost = $this->pricing->calculateProviderCost($usage, $rates);
            $billedCost = $this->pricing->calculateBilledCost($providerCost);
            $settlementDelta = $lockedGeneration->heldCost()->subtract($billedCost);
            $nowUtc = CarbonImmutable::now('UTC');

            $newBalance = $lockedUser->balance_nanodollars + $settlementDelta->nanodollars();
            if (! $settlementDelta->isZero()) {
                $lockedUser->balance_nanodollars = $newBalance;
                $lockedUser->save();
            }

            $entryType = $settlementDelta->isNegative()
                ? LedgerEntryType::GenerationSettlementCharge
                : LedgerEntryType::GenerationSettlementRefund;

            CreditLedgerEntry::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => $lockedGeneration->id,
                'type' => $entryType,
                'amount_nanodollars' => $settlementDelta->nanodollars(),
                'balance_after_nanodollars' => $newBalance,
                'idempotency_key' => "generation:{$lockedGeneration->id}:settle",
                'description' => $settlementDelta->isNegative()
                    ? 'Final settlement adjustment above held estimate'
                    : 'Unused hold released after final token settlement',
                'metadata' => [
                    'provider_cost_usd' => $providerCost->toDecimalString(),
                    'billed_cost_usd' => $billedCost->toDecimalString(),
                    'held_cost_usd' => $lockedGeneration->heldCost()->toDecimalString(),
                ],
                'created_at' => $nowUtc,
            ]);

            $lockedGeneration->provider_id = $providerGeneration->id;
            $lockedGeneration->status = GenerationStatus::Succeeded;
            $lockedGeneration->rates_snapshot = $rates->toArray();
            $lockedGeneration->usage_snapshot = $usage->toArray();
            $lockedGeneration->provider_cost_nanodollars = $providerCost->nanodollars();
            $lockedGeneration->billed_cost_nanodollars = $billedCost->nanodollars();
            $lockedGeneration->image_url = $providerGeneration->imageUrl;
            $lockedGeneration->image_url_expires_at = $providerGeneration->imageUrlExpiresAt;
            $lockedGeneration->error_code = null;
            $lockedGeneration->error_message = null;
            $lockedGeneration->submitted_at = $lockedGeneration->submitted_at ?? $providerGeneration->createdAt ?? $nowUtc;
            $lockedGeneration->started_at = $providerGeneration->startedAt ?? $lockedGeneration->started_at;
            $lockedGeneration->completed_at = ($providerGeneration->completedAt ?? $nowUtc)->utc();
            $lockedGeneration->settled_at = $nowUtc;
            $lockedGeneration->save();

            return $lockedGeneration;
        });
    }
}
