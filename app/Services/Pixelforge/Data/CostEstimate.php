<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Support\Money;

final readonly class CostEstimate
{
    public function __construct(
        public int $promptCharCount,
        public int $expectedInputTextTokens,
        public int $maxInputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $minReasoningTokens,
        public int $expectedReasoningTokens,
        public int $maxReasoningTokens,
        public Money $expectedProviderCost,
        public Money $expectedBilledCost,
        public Money $maxProviderCost,
        public Money $maxBilledCost,
        public TokenRates $rates,
    ) {}
}
