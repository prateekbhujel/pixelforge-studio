<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use InvalidArgumentException;

final readonly class PricingCatalog
{
    public const int VARIANCE_SCALE = 10_000;

    /**
     * @param  array<string, array<string, int>>  $outputTokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens
     */
    public function __construct(
        public TokenRates $rates,
        public int $charactersPerTextToken,
        public int $textTokenVarianceBasisPoints,
        public int $perReferenceImageTokens,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (! isset($data['rates']) || ! is_array($data['rates']) || ! isset($data['tokens']) || ! is_array($data['tokens'])) {
            throw new InvalidArgumentException('Invalid Pixelforge pricing catalog payload.');
        }

        $tokens = $data['tokens'];
        $varianceRaw = (string) ($tokens['text_token_variance'] ?? '0.15');
        $varianceNano = Money::fromDecimalString($varianceRaw)->nanodollars();
        $varianceBasisPoints = intdiv($varianceNano, 100_000);

        $outputMap = [];
        foreach (ImageQuality::cases() as $quality) {
            foreach (ImageSize::cases() as $size) {
                $count = $tokens['output'][$quality->value][$size->value] ?? null;
                if (! is_int($count)) {
                    throw new InvalidArgumentException("Missing output token count for {$quality->value}/{$size->value}.");
                }
                $outputMap[$quality->value][$size->value] = $count;
            }
        }

        $reasoningMap = [];
        foreach (ImageQuality::cases() as $quality) {
            $min = $tokens['reasoning'][$quality->value]['min'] ?? null;
            $max = $tokens['reasoning'][$quality->value]['max'] ?? null;
            if (! is_int($min) || ! is_int($max)) {
                throw new InvalidArgumentException("Missing reasoning token bounds for {$quality->value}.");
            }
            $reasoningMap[$quality->value] = ['min' => $min, 'max' => $max];
        }

        $charsPerToken = $tokens['characters_per_text_token'] ?? null;
        $perRefImage = $tokens['per_reference_image'] ?? null;
        if (! is_int($charsPerToken) || $charsPerToken <= 0 || ! is_int($perRefImage) || $perRefImage < 0) {
            throw new InvalidArgumentException('Invalid text/image token configuration in pricing catalog.');
        }

        return new self(
            rates: TokenRates::fromArray($data['rates']),
            charactersPerTextToken: $charsPerToken,
            textTokenVarianceBasisPoints: $varianceBasisPoints,
            perReferenceImageTokens: $perRefImage,
            outputTokens: $outputMap,
            reasoningTokens: $reasoningMap,
        );
    }

    public function outputTokensFor(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /**
     * @return array{min: int, max: int}
     */
    public function reasoningRangeFor(ImageQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rates' => $this->rates->toArray(),
            'tokens' => [
                'characters_per_text_token' => $this->charactersPerTextToken,
                'text_token_variance' => Money::fromNanodollars($this->textTokenVarianceBasisPoints * 100_000)->toDecimalString(4),
                'per_reference_image' => $this->perReferenceImageTokens,
                'output' => $this->outputTokens,
                'reasoning' => $this->reasoningTokens,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendArray(int $markupPercent): array
    {
        return [
            'markup_percent' => $markupPercent,
            'rates' => $this->rates->toArray(),
            'rates_nanodollars_per_million' => [
                'input_text_tokens' => Money::fromDecimalString($this->rates->inputTextTokens)->nanodollars(),
                'input_image_tokens' => Money::fromDecimalString($this->rates->inputImageTokens)->nanodollars(),
                'output_tokens' => Money::fromDecimalString($this->rates->outputTokens)->nanodollars(),
                'reasoning_tokens' => Money::fromDecimalString($this->rates->reasoningTokens)->nanodollars(),
            ],
            'tokens' => [
                'characters_per_text_token' => $this->charactersPerTextToken,
                'text_token_variance_bps' => $this->textTokenVarianceBasisPoints,
                'variance_scale' => self::VARIANCE_SCALE,
                'per_reference_image' => $this->perReferenceImageTokens,
                'output' => $this->outputTokens,
                'reasoning' => $this->reasoningTokens,
            ],
        ];
    }
}
