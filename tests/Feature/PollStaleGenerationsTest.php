<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Actions\Generations\CreateGeneration;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.pixelforge.api_key', 'test-api-key');
});

it('polls and reconciles generations stuck for more than 90 seconds while ignoring fresh ones', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
        '*/generations/gen_stale_succeeded' => Http::response(sampleProviderGenerationPayload([
            'id' => 'gen_stale_succeeded',
            'status' => 'succeeded',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => [],
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_stale_succeeded.png',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'usage' => [
                'input_text_tokens' => 4,
                'input_image_tokens' => 0,
                'output_tokens' => 280,
                'reasoning_tokens' => 100,
                'total_tokens' => 384,
            ],
            'completed_at' => '2026-11-04T14:05:00Z',
        ]), 200),
        '*/generations/gen_stale_missing' => Http::response([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'not_found',
                'message' => 'Not found.',
            ],
        ], 404),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $staleSucceeded = app(CreateGeneration::class)->execute($user, 'Stale succeeded', ImageSize::Square, ImageQuality::Low);
    $staleSucceeded->provider_id = 'gen_stale_succeeded';
    $staleSucceeded->status = GenerationStatus::Processing;
    $staleSucceeded->save();

    $staleMissing = app(CreateGeneration::class)->execute($user, 'Stale missing', ImageSize::Square, ImageQuality::Low);
    $staleMissing->provider_id = 'gen_stale_missing';
    $staleMissing->status = GenerationStatus::Queued;
    $staleMissing->save();

    $freshActive = app(CreateGeneration::class)->execute($user, 'Fresh queued', ImageSize::Square, ImageQuality::Low);
    $freshActive->provider_id = 'gen_fresh_001';
    $freshActive->status = GenerationStatus::Queued;
    $freshActive->save();

    $twoMinutesAgo = CarbonImmutable::now('UTC')->subSeconds(120)->toDateTimeString();
    DB::table('generations')
        ->whereIn('id', [$staleSucceeded->id, $staleMissing->id])
        ->update(['updated_at' => $twoMinutesAgo]);

    $this->artisan('pixelforge:poll-stale')
        ->assertSuccessful();

    $staleSucceeded->refresh();
    $staleMissing->refresh();
    $freshActive->refresh();

    // 4*5000 + 280*40000 + 100*12500 = 20_000 + 11_200_000 + 1_250_000 = 12_470_000
    // +25% = 15_587_500
    expect($staleSucceeded->status)->toBe(GenerationStatus::Succeeded)
        ->and($staleSucceeded->provider_cost_nanodollars)->toBe(12_470_000)
        ->and($staleSucceeded->billed_cost_nanodollars)->toBe(15_587_500)
        ->and($staleMissing->status)->toBe(GenerationStatus::Failed)
        ->and($staleMissing->error_code)->toBe('provider_not_found')
        ->and($staleMissing->billed_cost_nanodollars)->toBe(0)
        ->and($freshActive->status)->toBe(GenerationStatus::Queued);
});
