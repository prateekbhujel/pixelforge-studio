<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\GenerationStatus;
use App\Models\Generation;

final readonly class GenerationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Generation $generation): array
    {
        $estimated = $generation->estimatedBilledCost();
        $held = $generation->heldCost();
        $billed = $generation->billedCost();
        $provider = $generation->providerCost();

        return [
            'id' => $generation->id,
            'provider_id' => $generation->provider_id,
            'retried_from_id' => $generation->retried_from_id,
            'status' => $generation->status->value,
            'status_label' => $generation->status->label(),
            'is_active' => $generation->status->isActive(),
            'can_retry' => $generation->status === GenerationStatus::Failed,
            'prompt' => $generation->prompt,
            'prompt_char_count' => $generation->prompt_char_count,
            'size' => $generation->size->value,
            'size_label' => $generation->size->label(),
            'quality' => $generation->quality->value,
            'quality_label' => $generation->quality->label(),
            'reference_images' => $generation->reference_images,
            'estimated_billed_nanodollars' => $estimated->nanodollars(),
            'estimated_billed_display' => $estimated->toDisplayUsdString(2, 6),
            'held_cost_nanodollars' => $held->nanodollars(),
            'held_cost_display' => $held->toDisplayUsdString(2, 6),
            'provider_cost_nanodollars' => $provider?->nanodollars(),
            'provider_cost_exact' => $provider?->toExactUsdString(),
            'billed_cost_nanodollars' => $billed?->nanodollars(),
            'billed_cost_display' => $billed?->toDisplayUsdString(2, 6),
            'billed_cost_exact' => $billed?->toExactUsdString(),
            'usage' => $generation->usage_snapshot,
            'rates' => $generation->rates_snapshot,
            'image_url' => $generation->image_url,
            'image_url_expires_at' => $generation->image_url_expires_at?->utc()->toIso8601String(),
            'is_image_expired' => $generation->isImageExpired(),
            'error_code' => $generation->error_code,
            'error_message' => $generation->error_message,
            'created_at' => $generation->created_at?->utc()->toIso8601String(),
            'started_at' => $generation->started_at?->utc()->toIso8601String(),
            'completed_at' => $generation->completed_at?->utc()->toIso8601String(),
        ];
    }
}
