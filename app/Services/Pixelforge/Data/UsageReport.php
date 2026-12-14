<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Support\Money;
use InvalidArgumentException;

final readonly class UsageReport
{
    /**
     * @param  list<DailyUsage>  $days
     */
    public function __construct(
        public string $startDate,
        public string $endDate,
        public array $days,
        public int $totalGenerations,
        public int $totalInputTextTokens,
        public int $totalInputImageTokens,
        public int $totalOutputTokens,
        public int $totalReasoningTokens,
        public Money $totalCost,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (
            ! isset($data['start_date'], $data['end_date'], $data['data'], $data['total'])
            || ! is_string($data['start_date'])
            || ! is_string($data['end_date'])
            || ! is_array($data['data'])
            || ! is_array($data['total'])
            || ! isset($data['total']['cost_usd'])
            || ! is_string($data['total']['cost_usd'])
        ) {
            throw new InvalidArgumentException('Invalid usage report payload from Pixelforge.');
        }

        $days = [];
        foreach ($data['data'] as $day) {
            if (is_array($day)) {
                $days[] = DailyUsage::fromArray($day);
            }
        }

        $total = $data['total'];

        return new self(
            startDate: $data['start_date'],
            endDate: $data['end_date'],
            days: $days,
            totalGenerations: (int) ($total['generations'] ?? 0),
            totalInputTextTokens: (int) ($total['input_text_tokens'] ?? 0),
            totalInputImageTokens: (int) ($total['input_image_tokens'] ?? 0),
            totalOutputTokens: (int) ($total['output_tokens'] ?? 0),
            totalReasoningTokens: (int) ($total['reasoning_tokens'] ?? 0),
            totalCost: Money::fromDecimalString($total['cost_usd']),
        );
    }

    /**
     * @return array<string, DailyUsage>
     */
    public function daysByDate(): array
    {
        $indexed = [];
        foreach ($this->days as $day) {
            $indexed[$day->date] = $day;
        }

        return $indexed;
    }
}
