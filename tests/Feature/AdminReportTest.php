<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use App\Services\AdminReportService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config()->set('services.pixelforge.api_key', 'test-api-key');
});

it('aggregates daily and per-user spend, provider cost, and profit by UTC completed_at and reconciles to $0.000000000 delta', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Admin']);
    $alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
    $bob = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

    // Gen 1: Created Nov 1 23:59:50 UTC, completed Nov 2 00:00:10 UTC -> MUST group under Nov 2 UTC!
    Generation::query()->create([
        'user_id' => $alice->id,
        'provider_id' => 'gen_day2_cross_midnight',
        'request_idempotency_key' => Str::uuid()->toString(),
        'status' => GenerationStatus::Succeeded,
        'prompt' => 'Midnight boundary test',
        'prompt_char_count' => 22,
        'size' => ImageSize::Square,
        'quality' => ImageQuality::Medium,
        'reference_images' => [],
        'estimated_provider_cost_nanodollars' => 50_000_000,
        'estimated_billed_cost_nanodollars' => 62_500_000,
        'max_provider_cost_nanodollars' => 70_000_000,
        'held_cost_nanodollars' => 87_500_000,
        'provider_cost_nanodollars' => 54_060_000, // $0.054060000
        'billed_cost_nanodollars' => 67_575_000,   // $0.067575000 (profit: 13_515_000)
        'usage_snapshot' => [
            'input_text_tokens' => 12,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 800,
            'total_tokens' => 1912,
        ],
        'created_at' => CarbonImmutable::parse('2026-11-01T23:59:50Z'),
        'completed_at' => CarbonImmutable::parse('2026-11-02T00:00:10Z'),
        'settled_at' => CarbonImmutable::parse('2026-11-02T00:00:12Z'),
    ]);

    // Gen 2: Completed on Nov 1 UTC for Bob
    Generation::query()->create([
        'user_id' => $bob->id,
        'provider_id' => 'gen_day1_bob',
        'request_idempotency_key' => Str::uuid()->toString(),
        'status' => GenerationStatus::Succeeded,
        'prompt' => 'Nov 1 generation',
        'prompt_char_count' => 16,
        'size' => ImageSize::Square,
        'quality' => ImageQuality::Low,
        'reference_images' => [],
        'estimated_provider_cost_nanodollars' => 12_000_000,
        'estimated_billed_cost_nanodollars' => 15_000_000,
        'max_provider_cost_nanodollars' => 18_000_000,
        'held_cost_nanodollars' => 22_500_000,
        'provider_cost_nanodollars' => 12_470_000, // $0.012470000
        'billed_cost_nanodollars' => 15_587_500,   // $0.015587500 (profit: 3_117_500)
        'usage_snapshot' => [
            'input_text_tokens' => 4,
            'input_image_tokens' => 0,
            'output_tokens' => 280,
            'reasoning_tokens' => 100,
            'total_tokens' => 384,
        ],
        'created_at' => CarbonImmutable::parse('2026-11-01T10:00:00Z'),
        'completed_at' => CarbonImmutable::parse('2026-11-01T10:00:25Z'),
        'settled_at' => CarbonImmutable::parse('2026-11-01T10:00:26Z'),
    ]);

    // Gen 3: Failed on Nov 1 -> must contribute $0 to spend, provider cost, and profit
    Generation::query()->create([
        'user_id' => $bob->id,
        'provider_id' => 'gen_day1_failed',
        'request_idempotency_key' => Str::uuid()->toString(),
        'status' => GenerationStatus::Failed,
        'prompt' => 'Failed generation',
        'prompt_char_count' => 17,
        'size' => ImageSize::Square,
        'quality' => ImageQuality::Low,
        'reference_images' => [],
        'estimated_provider_cost_nanodollars' => 12_000_000,
        'estimated_billed_cost_nanodollars' => 15_000_000,
        'max_provider_cost_nanodollars' => 18_000_000,
        'held_cost_nanodollars' => 22_500_000,
        'provider_cost_nanodollars' => 0,
        'billed_cost_nanodollars' => 0,
        'error_code' => 'generation_failed',
        'error_message' => 'Model failure',
        'created_at' => CarbonImmutable::parse('2026-11-01T12:00:00Z'),
        'completed_at' => CarbonImmutable::parse('2026-11-01T12:00:15Z'),
        'settled_at' => CarbonImmutable::parse('2026-11-01T12:00:16Z'),
    ]);

    Http::fake([
        '*/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-02',
            'data' => [
                [
                    'date' => '2026-11-01',
                    'generations' => 1,
                    'input_text_tokens' => 4,
                    'input_image_tokens' => 0,
                    'output_tokens' => 280,
                    'reasoning_tokens' => 100,
                    'cost_usd' => '0.012470000',
                ],
                [
                    'date' => '2026-11-02',
                    'generations' => 1,
                    'input_text_tokens' => 12,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 800,
                    'cost_usd' => '0.054060000',
                ],
            ],
            'total' => [
                'generations' => 2,
                'input_text_tokens' => 16,
                'input_image_tokens' => 0,
                'output_tokens' => 1380,
                'reasoning_tokens' => 900,
                'cost_usd' => '0.066530000',
            ],
        ], 200),
    ]);

    $report = app(AdminReportService::class)->build('2026-11-01', '2026-11-02', true);

    expect($report['summary']['generations'])->toBe(2)
        ->and($report['summary']['provider_cost_nanodollars'])->toBe(66_530_000)
        ->and($report['summary']['billed_cost_nanodollars'])->toBe(83_162_500)
        ->and($report['summary']['profit_nanodollars'])->toBe(16_632_500);

    $dailyByDate = collect($report['daily'])->keyBy('date');
    expect($dailyByDate['2026-11-01']['generations'])->toBe(1)
        ->and($dailyByDate['2026-11-01']['provider_cost_exact'])->toBe('$0.012470000')
        ->and($dailyByDate['2026-11-02']['generations'])->toBe(1)
        ->and($dailyByDate['2026-11-02']['provider_cost_exact'])->toBe('$0.054060000');

    $usersByEmail = collect($report['users'])->keyBy('email');
    expect($usersByEmail['alice@example.com']['succeeded_generations'])->toBe(1)
        ->and($usersByEmail['alice@example.com']['profit_nanodollars'])->toBe(13_515_000)
        ->and($usersByEmail['bob@example.com']['succeeded_generations'])->toBe(1)
        ->and($usersByEmail['bob@example.com']['failed_generations'])->toBe(1)
        ->and($usersByEmail['bob@example.com']['provider_cost_nanodollars'])->toBe(12_470_000);

    expect($report['reconciliation']['ok'])->toBeTrue()
        ->and($report['reconciliation']['matched'])->toBeTrue()
        ->and($report['reconciliation']['delta_nanodollars'])->toBe(0)
        ->and($report['reconciliation']['delta_exact'])->toBe('$0.000000000');

    // Also verify HTTP Inertia endpoint renders for admin with reconcile=1
    $this->actingAs($admin)
        ->get('/admin/reports?start_date=2026-11-01&end_date=2026-11-02&reconcile=1')
        ->assertOk();
});

it('reports the exact non-zero nanodollar delta when local provider costs diverge from GET /v1/usage', function (): void {
    Http::fake([
        '*/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
            'data' => [
                [
                    'date' => '2026-11-01',
                    'generations' => 1,
                    'input_text_tokens' => 4,
                    'input_image_tokens' => 0,
                    'output_tokens' => 280,
                    'reasoning_tokens' => 100,
                    'cost_usd' => '0.012470000',
                ],
            ],
            'total' => [
                'generations' => 1,
                'input_text_tokens' => 4,
                'input_image_tokens' => 0,
                'output_tokens' => 280,
                'reasoning_tokens' => 100,
                'cost_usd' => '0.012470000',
            ],
        ], 200),
    ]);

    $report = app(AdminReportService::class)->build('2026-11-01', '2026-11-01', true);

    expect($report['reconciliation']['ok'])->toBeTrue()
        ->and($report['reconciliation']['matched'])->toBeFalse()
        ->and($report['reconciliation']['delta_nanodollars'])->toBe(-12_470_000)
        ->and($report['reconciliation']['delta_exact'])->toBe('-$0.012470000');
});
