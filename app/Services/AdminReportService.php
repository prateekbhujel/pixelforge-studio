<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Exceptions\PixelforgeApiException;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Carbon\CarbonImmutable;

final readonly class AdminReportService
{
    public function __construct(
        private PixelforgeClient $client,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(string $startDate, string $endDate, bool $reconcile = false): array
    {
        $startUtc = CarbonImmutable::createFromFormat('Y-m-d', $startDate, 'UTC')->startOfDay();
        $endUtc = CarbonImmutable::createFromFormat('Y-m-d', $endDate, 'UTC')->endOfDay();

        /** @var array<string, array{date: string, generations: int, input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int, provider_cost_nanodollars: int, billed_cost_nanodollars: int, profit_nanodollars: int}> $daily */
        $daily = [];
        for ($cursor = $startUtc; $cursor->lessThanOrEqualTo($endUtc); $cursor = $cursor->addDay()) {
            $key = $cursor->toDateString();
            $daily[$key] = [
                'date' => $key,
                'generations' => 0,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'total_tokens' => 0,
                'provider_cost_nanodollars' => 0,
                'billed_cost_nanodollars' => 0,
                'profit_nanodollars' => 0,
            ];
        }

        /** @var array<int, array{user_id: int, name: string, email: string, balance_nanodollars: int, succeeded_generations: int, failed_generations: int, provider_cost_nanodollars: int, billed_cost_nanodollars: int, profit_nanodollars: int}> $byUser */
        $byUser = [];
        $users = User::query()
            ->select(['id', 'name', 'email', 'balance_nanodollars'])
            ->orderBy('name')
            ->get();

        foreach ($users as $user) {
            $byUser[$user->id] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'balance_nanodollars' => (int) $user->balance_nanodollars,
                'succeeded_generations' => 0,
                'failed_generations' => 0,
                'provider_cost_nanodollars' => 0,
                'billed_cost_nanodollars' => 0,
                'profit_nanodollars' => 0,
            ];
        }

        $totalGenerations = 0;
        $totalInputText = 0;
        $totalInputImage = 0;
        $totalOutput = 0;
        $totalReasoning = 0;
        $totalProviderNano = 0;
        $totalBilledNano = 0;

        $generations = Generation::query()
            ->select([
                'id',
                'user_id',
                'status',
                'provider_cost_nanodollars',
                'billed_cost_nanodollars',
                'usage_snapshot',
                'completed_at',
            ])
            ->whereIn('status', [GenerationStatus::Succeeded->value, GenerationStatus::Failed->value])
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->cursor();

        foreach ($generations as $generation) {
            if ($generation->status === GenerationStatus::Failed) {
                if (isset($byUser[$generation->user_id])) {
                    $byUser[$generation->user_id]['failed_generations']++;
                }

                continue;
            }

            if ($generation->completed_at === null) {
                continue;
            }

            $utcDate = $generation->completed_at->utc()->toDateString();
            if (! isset($daily[$utcDate])) {
                continue;
            }

            $providerNano = (int) ($generation->provider_cost_nanodollars ?? 0);
            $billedNano = (int) ($generation->billed_cost_nanodollars ?? 0);
            $profitNano = $billedNano - $providerNano;

            $usage = $generation->usage_snapshot ?? [];
            $inText = (int) ($usage['input_text_tokens'] ?? 0);
            $inImg = (int) ($usage['input_image_tokens'] ?? 0);
            $outTok = (int) ($usage['output_tokens'] ?? 0);
            $reasonTok = (int) ($usage['reasoning_tokens'] ?? 0);
            $totTok = (int) ($usage['total_tokens'] ?? ($inText + $inImg + $outTok + $reasonTok));

            $daily[$utcDate]['generations']++;
            $daily[$utcDate]['input_text_tokens'] += $inText;
            $daily[$utcDate]['input_image_tokens'] += $inImg;
            $daily[$utcDate]['output_tokens'] += $outTok;
            $daily[$utcDate]['reasoning_tokens'] += $reasonTok;
            $daily[$utcDate]['total_tokens'] += $totTok;
            $daily[$utcDate]['provider_cost_nanodollars'] += $providerNano;
            $daily[$utcDate]['billed_cost_nanodollars'] += $billedNano;
            $daily[$utcDate]['profit_nanodollars'] += $profitNano;

            if (isset($byUser[$generation->user_id])) {
                $byUser[$generation->user_id]['succeeded_generations']++;
                $byUser[$generation->user_id]['provider_cost_nanodollars'] += $providerNano;
                $byUser[$generation->user_id]['billed_cost_nanodollars'] += $billedNano;
                $byUser[$generation->user_id]['profit_nanodollars'] += $profitNano;
            }

            $totalGenerations++;
            $totalInputText += $inText;
            $totalInputImage += $inImg;
            $totalOutput += $outTok;
            $totalReasoning += $reasonTok;
            $totalProviderNano += $providerNano;
            $totalBilledNano += $billedNano;
        }

        $totalProfitNano = $totalBilledNano - $totalProviderNano;

        $reconciliation = null;
        if ($reconcile) {
            $reconciliation = $this->reconcileWithPixelforge(
                startDate: $startDate,
                endDate: $endDate,
                daily: $daily,
                localTotalProviderNano: $totalProviderNano,
                localTotalGenerations: $totalGenerations,
            );
        }

        $formattedDaily = array_values(array_map(
            static fn (array $row): array => [
                ...$row,
                'provider_cost_display' => Money::fromNanodollars($row['provider_cost_nanodollars'])->toDisplayUsdString(2, 6),
                'provider_cost_exact' => Money::fromNanodollars($row['provider_cost_nanodollars'])->toExactUsdString(),
                'billed_cost_display' => Money::fromNanodollars($row['billed_cost_nanodollars'])->toDisplayUsdString(2, 6),
                'billed_cost_exact' => Money::fromNanodollars($row['billed_cost_nanodollars'])->toExactUsdString(),
                'profit_display' => Money::fromNanodollars($row['profit_nanodollars'])->toDisplayUsdString(2, 6),
                'profit_exact' => Money::fromNanodollars($row['profit_nanodollars'])->toExactUsdString(),
            ],
            array_reverse($daily, true),
        ));

        $formattedUsers = array_values(array_map(
            static fn (array $row): array => [
                ...$row,
                'balance_display' => Money::fromNanodollars($row['balance_nanodollars'])->toDisplayUsdString(2, 6),
                'provider_cost_display' => Money::fromNanodollars($row['provider_cost_nanodollars'])->toDisplayUsdString(2, 6),
                'provider_cost_exact' => Money::fromNanodollars($row['provider_cost_nanodollars'])->toExactUsdString(),
                'billed_cost_display' => Money::fromNanodollars($row['billed_cost_nanodollars'])->toDisplayUsdString(2, 6),
                'billed_cost_exact' => Money::fromNanodollars($row['billed_cost_nanodollars'])->toExactUsdString(),
                'profit_display' => Money::fromNanodollars($row['profit_nanodollars'])->toDisplayUsdString(2, 6),
                'profit_exact' => Money::fromNanodollars($row['profit_nanodollars'])->toExactUsdString(),
            ],
            $byUser,
        ));

        usort(
            $formattedUsers,
            static fn (array $a, array $b): int => $b['billed_cost_nanodollars'] <=> $a['billed_cost_nanodollars'],
        );

        return [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => [
                'generations' => $totalGenerations,
                'input_text_tokens' => $totalInputText,
                'input_image_tokens' => $totalInputImage,
                'output_tokens' => $totalOutput,
                'reasoning_tokens' => $totalReasoning,
                'total_tokens' => $totalInputText + $totalInputImage + $totalOutput + $totalReasoning,
                'provider_cost_nanodollars' => $totalProviderNano,
                'provider_cost_display' => Money::fromNanodollars($totalProviderNano)->toDisplayUsdString(2, 6),
                'provider_cost_exact' => Money::fromNanodollars($totalProviderNano)->toExactUsdString(),
                'billed_cost_nanodollars' => $totalBilledNano,
                'billed_cost_display' => Money::fromNanodollars($totalBilledNano)->toDisplayUsdString(2, 6),
                'billed_cost_exact' => Money::fromNanodollars($totalBilledNano)->toExactUsdString(),
                'profit_nanodollars' => $totalProfitNano,
                'profit_display' => Money::fromNanodollars($totalProfitNano)->toDisplayUsdString(2, 6),
                'profit_exact' => Money::fromNanodollars($totalProfitNano)->toExactUsdString(),
            ],
            'daily' => $formattedDaily,
            'users' => $formattedUsers,
            'reconciliation' => $reconciliation,
        ];
    }

    /**
     * @param  array<string, array{date: string, generations: int, input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int, provider_cost_nanodollars: int, billed_cost_nanodollars: int, profit_nanodollars: int}>  $daily
     * @return array<string, mixed>
     */
    private function reconcileWithPixelforge(
        string $startDate,
        string $endDate,
        array $daily,
        int $localTotalProviderNano,
        int $localTotalGenerations,
    ): array {
        try {
            $remote = $this->client->getUsage($startDate, $endDate);
        } catch (PixelforgeApiException $exception) {
            return [
                'ok' => false,
                'error' => $exception->getMessage(),
                'checked_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            ];
        }

        $remoteByDate = $remote->daysByDate();
        $deltaNano = $localTotalProviderNano - $remote->totalCost->nanodollars();
        $deltaMoney = Money::fromNanodollars($deltaNano);

        $dailyDiffs = [];
        $allDaysMatched = true;

        foreach (array_reverse($daily, true) as $date => $localDay) {
            $remoteDay = $remoteByDate[$date] ?? null;
            $remoteNano = $remoteDay !== null ? $remoteDay->cost->nanodollars() : 0;
            $remoteCount = $remoteDay !== null ? $remoteDay->generations : 0;
            $dayDelta = $localDay['provider_cost_nanodollars'] - $remoteNano;
            $matched = $dayDelta === 0 && $localDay['generations'] === $remoteCount;

            if (! $matched) {
                $allDaysMatched = false;
            }

            $dailyDiffs[$date] = [
                'date' => $date,
                'local_generations' => $localDay['generations'],
                'remote_generations' => $remoteCount,
                'local_cost_nanodollars' => $localDay['provider_cost_nanodollars'],
                'local_cost_exact' => Money::fromNanodollars($localDay['provider_cost_nanodollars'])->toExactUsdString(),
                'remote_cost_nanodollars' => $remoteNano,
                'remote_cost_exact' => Money::fromNanodollars($remoteNano)->toExactUsdString(),
                'delta_nanodollars' => $dayDelta,
                'delta_exact' => Money::fromNanodollars($dayDelta)->toExactUsdString(),
                'matched' => $matched,
            ];
        }

        return [
            'ok' => true,
            'matched' => $deltaNano === 0 && $localTotalGenerations === $remote->totalGenerations && $allDaysMatched,
            'checked_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'local_generations' => $localTotalGenerations,
            'remote_generations' => $remote->totalGenerations,
            'local_provider_cost_nanodollars' => $localTotalProviderNano,
            'local_provider_cost_exact' => Money::fromNanodollars($localTotalProviderNano)->toExactUsdString(),
            'remote_provider_cost_nanodollars' => $remote->totalCost->nanodollars(),
            'remote_provider_cost_exact' => $remote->totalCost->toExactUsdString(),
            'delta_nanodollars' => $deltaNano,
            'delta_exact' => $deltaMoney->toExactUsdString(),
            'daily_by_date' => $dailyDiffs,
        ];
    }
}
