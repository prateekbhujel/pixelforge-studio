<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\LedgerEntryType;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CreateGeneration
{
    public function __construct(
        private PricingService $pricing,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     */
    public function execute(
        User $user,
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages = [],
        ?string $retriedFromId = null,
    ): Generation {
        $normalizedReferences = array_values($referenceImages);
        $estimate = $this->pricing->estimate($prompt, $size, $quality, $normalizedReferences);

        $generation = DB::transaction(function () use ($user, $prompt, $size, $quality, $normalizedReferences, $retriedFromId, $estimate): Generation {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->balance()->lessThan($estimate->maxBilledCost)) {
                throw new InsufficientCreditsException(
                    required: $estimate->maxBilledCost,
                    available: $lockedUser->balance(),
                );
            }

            $generation = Generation::query()->create([
                'user_id' => $lockedUser->id,
                'retried_from_id' => $retriedFromId,
                'request_idempotency_key' => Str::uuid()->toString(),
                'status' => GenerationStatus::PendingSubmission,
                'prompt' => $prompt,
                'prompt_char_count' => $estimate->promptCharCount,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $normalizedReferences,
                'estimated_provider_cost_nanodollars' => $estimate->expectedProviderCost->nanodollars(),
                'estimated_billed_cost_nanodollars' => $estimate->expectedBilledCost->nanodollars(),
                'max_provider_cost_nanodollars' => $estimate->maxProviderCost->nanodollars(),
                'held_cost_nanodollars' => $estimate->maxBilledCost->nanodollars(),
                'rates_snapshot' => $estimate->rates->toArray(),
            ]);

            $holdAmount = $estimate->maxBilledCost->nanodollars();
            $newBalance = $lockedUser->balance_nanodollars - $holdAmount;
            $lockedUser->balance_nanodollars = $newBalance;
            $lockedUser->save();

            CreditLedgerEntry::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => $generation->id,
                'type' => LedgerEntryType::GenerationHold,
                'amount_nanodollars' => -$holdAmount,
                'balance_after_nanodollars' => $newBalance,
                'idempotency_key' => "generation:{$generation->id}:hold",
                'description' => "Max cost hold for {$size->value} ({$quality->value}) generation",
                'metadata' => [
                    'estimated_billed_usd' => $estimate->expectedBilledCost->toDecimalString(),
                    'max_billed_usd' => $estimate->maxBilledCost->toDecimalString(),
                ],
                'created_at' => CarbonImmutable::now('UTC'),
            ]);

            return $generation;
        });

        SubmitGenerationJob::dispatch($generation->id);

        return $generation;
    }
}
