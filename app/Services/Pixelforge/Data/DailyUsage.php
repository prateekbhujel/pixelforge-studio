<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Support\Money;
use InvalidArgumentException;

final readonly class DailyUsage
{
    public function __construct(
        public string $date,
        public int $generations,
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public Money $cost,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (! isset($data['date'], $data['cost_usd']) || ! is_string($data['date']) || ! is_string($data['cost_usd'])) {
            throw new InvalidArgumentException('Invalid daily usage record from Pixelforge.');
        }

        return new self(
            date: $data['date'],
            generations: (int) ($data['generations'] ?? 0),
            inputTextTokens: (int) ($data['input_text_tokens'] ?? 0),
            inputImageTokens: (int) ($data['input_image_tokens'] ?? 0),
            outputTokens: (int) ($data['output_tokens'] ?? 0),
            reasoningTokens: (int) ($data['reasoning_tokens'] ?? 0),
            cost: Money::fromDecimalString($data['cost_usd']),
        );
    }
}
