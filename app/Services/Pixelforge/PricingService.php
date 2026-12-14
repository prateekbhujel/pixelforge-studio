<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\CostEstimate;
use App\Services\Pixelforge\Data\PricingCatalog;
use App\Services\Pixelforge\Data\TokenRates;
use App\Services\Pixelforge\Data\TokenUsage;
use App\Support\Money;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Throwable;

final readonly class PricingService
{
    private const string CACHE_KEY = 'pixelforge:pricing:current';

    private const string FALLBACK_CACHE_KEY = 'pixelforge:pricing:fallback';

    private const int FALLBACK_TTL_SECONDS = 86_400;

    public function __construct(
        private PixelforgeClient $client,
        private CacheRepository $cache,
        private int $cacheTtlSeconds = 300,
        private int $markupPercent = 25,
    ) {}

    public function markupPercent(): int
    {
        return $this->markupPercent;
    }

    public function current(): PricingCatalog
    {
        $cached = $this->cache->get(self::CACHE_KEY);
        if (is_array($cached)) {
            return PricingCatalog::fromArray($cached);
        }

        try {
            $catalog = $this->client->getPricing();
            $serialized = $catalog->toArray();

            $this->cache->put(self::CACHE_KEY, $serialized, $this->cacheTtlSeconds);
            $this->cache->put(self::FALLBACK_CACHE_KEY, $serialized, self::FALLBACK_TTL_SECONDS);

            return $catalog;
        } catch (Throwable $exception) {
            $fallback = $this->cache->get(self::FALLBACK_CACHE_KEY);
            if (is_array($fallback)) {
                return PricingCatalog::fromArray($fallback);
            }

            throw $exception;
        }
    }

    /**
     * @param  list<string>  $referenceImages
     */
    public function estimate(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages = [],
        ?PricingCatalog $catalog = null,
    ): CostEstimate {
        $activeCatalog = $catalog ?? $this->current();

        $charCount = mb_strlen($prompt, 'UTF-8');
        $expectedInputTextTokens = $charCount === 0
            ? 0
            : intdiv($charCount + $activeCatalog->charactersPerTextToken - 1, $activeCatalog->charactersPerTextToken);

        $maxInputTextTokens = $expectedInputTextTokens === 0
            ? 0
            : intdiv(
                ($expectedInputTextTokens * (PricingCatalog::VARIANCE_SCALE + $activeCatalog->textTokenVarianceBasisPoints))
                + (PricingCatalog::VARIANCE_SCALE - 1),
                PricingCatalog::VARIANCE_SCALE,
            );

        $inputImageTokens = count($referenceImages) * $activeCatalog->perReferenceImageTokens;
        $outputTokens = $activeCatalog->outputTokensFor($quality, $size);
        $reasoningRange = $activeCatalog->reasoningRangeFor($quality);
        $minReasoningTokens = $reasoningRange['min'];
        $maxReasoningTokens = $reasoningRange['max'];
        $expectedReasoningTokens = intdiv($minReasoningTokens + $maxReasoningTokens, 2);

        $expectedUsage = new TokenUsage(
            inputTextTokens: $expectedInputTextTokens,
            inputImageTokens: $inputImageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: $expectedReasoningTokens,
            totalTokens: $expectedInputTextTokens + $inputImageTokens + $outputTokens + $expectedReasoningTokens,
        );

        $maxUsage = new TokenUsage(
            inputTextTokens: $maxInputTextTokens,
            inputImageTokens: $inputImageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: $maxReasoningTokens,
            totalTokens: $maxInputTextTokens + $inputImageTokens + $outputTokens + $maxReasoningTokens,
        );

        $expectedProviderCost = $this->calculateProviderCost($expectedUsage, $activeCatalog->rates);
        $maxProviderCost = $this->calculateProviderCost($maxUsage, $activeCatalog->rates);

        return new CostEstimate(
            promptCharCount: $charCount,
            expectedInputTextTokens: $expectedInputTextTokens,
            maxInputTextTokens: $maxInputTextTokens,
            inputImageTokens: $inputImageTokens,
            outputTokens: $outputTokens,
            minReasoningTokens: $minReasoningTokens,
            expectedReasoningTokens: $expectedReasoningTokens,
            maxReasoningTokens: $maxReasoningTokens,
            expectedProviderCost: $expectedProviderCost,
            expectedBilledCost: $this->calculateBilledCost($expectedProviderCost),
            maxProviderCost: $maxProviderCost,
            maxBilledCost: $this->calculateBilledCost($maxProviderCost),
            rates: $activeCatalog->rates,
        );
    }

    public function calculateProviderCost(TokenUsage $usage, TokenRates $rates): Money
    {
        return Money::fromTokensAtRatePerMillion($usage->inputTextTokens, $rates->inputTextTokens)
            ->add(Money::fromTokensAtRatePerMillion($usage->inputImageTokens, $rates->inputImageTokens))
            ->add(Money::fromTokensAtRatePerMillion($usage->outputTokens, $rates->outputTokens))
            ->add(Money::fromTokensAtRatePerMillion($usage->reasoningTokens, $rates->reasoningTokens));
    }

    public function calculateBilledCost(Money $providerCost): Money
    {
        return $providerCost->applyMarkupPercent($this->markupPercent);
    }
}
