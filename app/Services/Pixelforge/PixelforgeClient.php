<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\PricingCatalog;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Services\Pixelforge\Data\UsageReport;

interface PixelforgeClient
{
    public function getPricing(): PricingCatalog;

    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function createGeneration(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages,
        array $metadata,
        string $idempotencyKey,
    ): ProviderGeneration;

    public function getGeneration(string $providerGenerationId): ProviderGeneration;

    public function getUsage(string $startDate, string $endDate): UsageReport;
}
