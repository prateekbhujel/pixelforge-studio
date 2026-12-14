<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Actions\Generations\CreateGeneration;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\CreditLedgerEntry;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.pixelforge.webhook_secret', 'whsec_test_secret');
    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
    ]);
});

it('rejects invalid signatures and stale replay timestamps with 400 and responds 204 to valid ping', function (): void {
    $pingBody = json_encode([
        'id' => 'evt_ping_001',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => '2026-11-04T14:03:29Z',
    ], JSON_THROW_ON_ERROR);

    // Missing signature
    $this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json'], $pingBody)
        ->assertStatus(400);

    // Expired timestamp (> 300s old)
    $staleSig = signWebhookPayload($pingBody, 'whsec_test_secret', time() - 305);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $staleSig,
    ], $pingBody)->assertStatus(400);

    // Valid ping returns 204
    $validSig = signWebhookPayload($pingBody);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $validSig,
    ], $pingBody)->assertNoContent();
});

it('handles webhook arriving before POST returns via metadata.local_generation_id, deduplicates evt_ ids, and blocks out-of-order regressions', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Webhook arrives before POST returns [duplicate]',
        size: ImageSize::Square,
        quality: ImageQuality::Medium,
    );

    // At this moment, provider_id is still NULL because SubmitGenerationJob hasn't returned yet
    expect($generation->provider_id)->toBeNull()
        ->and($generation->status)->toBe(GenerationStatus::PendingSubmission);

    $succeededEvent = [
        'id' => 'evt_succeeded_001',
        'object' => 'event',
        'type' => 'generation.succeeded',
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => [
            'object' => sampleProviderGenerationPayload([
                'id' => 'gen_before_post_123',
                'status' => 'succeeded',
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => [],
                'metadata' => ['local_generation_id' => $generation->id],
                'image_url' => 'https://pixelforge.promptedit.dev/images/gen_before_post_123.png',
                'image_url_expires_at' => '2026-11-05T14:03:29Z',
                'usage' => [
                    'input_text_tokens' => 12,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 800,
                    'total_tokens' => 1912,
                ],
                'started_at' => '2026-11-04T14:03:13Z',
                'completed_at' => '2026-11-04T14:03:29Z',
            ]),
        ],
    ];

    $rawSucceeded = json_encode($succeededEvent, JSON_THROW_ON_ERROR);
    $headers = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => signWebhookPayload($rawSucceeded),
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
    ];

    // 1. First delivery settles via metadata.local_generation_id
    $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $rawSucceeded)
        ->assertNoContent();

    $generation->refresh();
    $user->refresh();

    // 12*5000 + 1100*40000 + 800*12500 = 60_000 + 44_000_000 + 10_000_000 = 54_060_000
    // +25% markup = 67_575_000
    expect($generation->provider_id)->toBe('gen_before_post_123')
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nanodollars)->toBe(54_060_000)
        ->and($generation->billed_cost_nanodollars)->toBe(67_575_000)
        ->and($user->balance_nanodollars)->toBe(5_000_000_000 - 67_575_000);

    // 2. Duplicate delivery of the exact same evt_ id (fresh signature timestamp)
    $dupHeaders = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => signWebhookPayload($rawSucceeded, 'whsec_test_secret', time() + 1),
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '2',
    ];
    $this->call('POST', '/webhooks/pixelforge', [], [], [], $dupHeaders, $rawSucceeded)
        ->assertNoContent();

    expect(WebhookEvent::query()->where('event_id', 'evt_succeeded_001')->count())->toBe(1)
        ->and($user->fresh()->balance_nanodollars)->toBe(5_000_000_000 - 67_575_000)
        ->and(CreditLedgerEntry::query()->where('generation_id', $generation->id)->count())->toBe(2);

    // 3. Out-of-order retried generation.processing event arriving AFTER succeeded
    $lateProcessing = [
        'id' => 'evt_processing_late_002',
        'object' => 'event',
        'type' => 'generation.processing',
        'created_at' => '2026-11-04T14:03:13Z',
        'data' => [
            'object' => sampleProviderGenerationPayload([
                'id' => 'gen_before_post_123',
                'status' => 'processing',
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => [],
                'metadata' => ['local_generation_id' => $generation->id],
                'started_at' => '2026-11-04T14:03:13Z',
            ]),
        ],
    ];

    $rawLate = json_encode($lateProcessing, JSON_THROW_ON_ERROR);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => signWebhookPayload($rawLate),
    ], $rawLate)->assertNoContent();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->billed_cost_nanodollars)->toBe(67_575_000)
        ->and($user->fresh()->balance_nanodollars)->toBe(5_000_000_000 - 67_575_000);
});

it('refunds 100% when receiving a generation.failed webhook', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Broken prompt [fail]',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );
    $generation->provider_id = 'gen_fail_999';
    $generation->status = GenerationStatus::Processing;
    $generation->save();

    $failedEvent = [
        'id' => 'evt_failed_999',
        'object' => 'event',
        'type' => 'generation.failed',
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => [
            'object' => sampleProviderGenerationPayload([
                'id' => 'gen_fail_999',
                'status' => 'failed',
                'size' => '1024x1024',
                'quality' => 'low',
                'reference_images' => [],
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'Something went wrong on our side.',
                ],
                'completed_at' => '2026-11-04T14:03:29Z',
            ]),
        ],
    ];

    $rawFailed = json_encode($failedEvent, JSON_THROW_ON_ERROR);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => signWebhookPayload($rawFailed),
    ], $rawFailed)->assertNoContent();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('internal_error')
        ->and($generation->provider_cost_nanodollars)->toBe(0)
        ->and($generation->billed_cost_nanodollars)->toBe(0)
        ->and($user->fresh()->balance_nanodollars)->toBe(5_000_000_000);
});
