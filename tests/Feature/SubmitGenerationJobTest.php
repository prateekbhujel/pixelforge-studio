<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Actions\Generations\CreateGeneration;
use App\Actions\Generations\FailGeneration;
use App\Actions\Generations\SyncGenerationState;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Jobs\SubmitGenerationJob;
use App\Models\User;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.pixelforge.api_key', 'test-api-key');
});

it('submits generation with Idempotency-Key and metadata.local_generation_id and transitions to queued', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
        '*/generations' => Http::response(sampleProviderGenerationPayload([
            'id' => 'gen_submit_001',
            'status' => 'queued',
        ]), 202),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Neon greenhouse in rain',
        size: ImageSize::Square,
        quality: ImageQuality::Medium,
    );

    $job = new SubmitGenerationJob($generation->id);
    $job->handle(app(PixelforgeClient::class), app(SyncGenerationState::class), app(FailGeneration::class));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toBe('gen_submit_001');

    Http::assertSent(function (HttpClientRequest $request) use ($generation): bool {
        if (! str_ends_with($request->url(), '/generations')) {
            return false;
        }

        return $request->header('Idempotency-Key') === [$generation->request_idempotency_key]
            && ($request['metadata']['local_generation_id'] ?? null) === $generation->id
            && $request['size'] === '1024x1024'
            && $request['quality'] === 'medium';
    });
});

it('fails immediately and refunds 100% on 400 content_policy_violation', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
        '*/generations' => Http::response([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'content_policy_violation',
                'message' => 'Prompt violates content policy.',
            ],
        ], 400),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Disallowed prompt [blocked]',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    $job = new SubmitGenerationJob($generation->id);
    $job->handle(app(PixelforgeClient::class), app(SyncGenerationState::class), app(FailGeneration::class));

    $generation->refresh();
    $user->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('content_policy_violation')
        ->and($generation->provider_cost_nanodollars)->toBe(0)
        ->and($generation->billed_cost_nanodollars)->toBe(0)
        ->and($user->balance_nanodollars)->toBe(5_000_000_000);
});

it('releases back to the queue respecting Retry-After on 429 and 503 and refunds when retries are exhausted', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
        '*/generations' => Http::sequence()
            ->push([
                'error' => [
                    'type' => 'rate_limit_error',
                    'code' => 'concurrency_limit_exceeded',
                    'message' => 'Too many concurrent generations.',
                ],
            ], 429, ['Retry-After' => '7'])
            ->push([
                'error' => [
                    'type' => 'api_error',
                    'code' => 'overloaded',
                    'message' => 'Pixelforge is overloaded.',
                ],
            ], 503, ['Retry-After' => '180']),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Busy queue test [overloaded]',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    // Attempt 1 -> 429 Retry-After: 7 => released with 7s delay, still active & held
    $releasedDelays = [];
    $fakeQueueJob = Mockery::mock(Job::class);
    $fakeQueueJob->shouldReceive('attempts')->andReturn(1);
    $fakeQueueJob->shouldReceive('release')->withArgs(function (int $delay) use (&$releasedDelays): bool {
        $releasedDelays[] = $delay;

        return true;
    })->once();

    $job = new SubmitGenerationJob($generation->id);
    $job->setJob($fakeQueueJob);
    $job->handle(app(PixelforgeClient::class), app(SyncGenerationState::class), app(FailGeneration::class));

    expect($releasedDelays)->toBe([7])
        ->and($generation->fresh()->status)->toBe(GenerationStatus::PendingSubmission)
        ->and($job->calculateBackoffSeconds(180))->toBe(SubmitGenerationJob::MAX_BACKOFF_SECONDS);

    // Final attempt (5 of 5) -> 503 => exhausted retries -> failed & refunded 100%
    $finalQueueJob = Mockery::mock(Job::class);
    $finalQueueJob->shouldReceive('attempts')->andReturn(5);

    $finalJob = new SubmitGenerationJob($generation->id);
    $finalJob->setJob($finalQueueJob);
    $finalJob->handle(app(PixelforgeClient::class), app(SyncGenerationState::class), app(FailGeneration::class));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->fresh()->error_code)->toBe('overloaded')
        ->and($user->fresh()->balance_nanodollars)->toBe(5_000_000_000);
});

it('fails immediately without retrying on 429 daily_limit_exceeded and refunds 100%', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
        '*/generations' => Http::response([
            'error' => [
                'type' => 'rate_limit_error',
                'code' => 'daily_limit_exceeded',
                'message' => 'Daily generation quota reached.',
            ],
        ], 429),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Daily quota test',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    $fakeQueueJob = Mockery::mock(Job::class);
    $fakeQueueJob->shouldReceive('attempts')->andReturn(1);
    $fakeQueueJob->shouldNotReceive('release');

    $job = new SubmitGenerationJob($generation->id);
    $job->setJob($fakeQueueJob);
    $job->handle(app(PixelforgeClient::class), app(SyncGenerationState::class), app(FailGeneration::class));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->fresh()->error_code)->toBe('daily_limit_exceeded')
        ->and($user->fresh()->balance_nanodollars)->toBe(5_000_000_000);
});

it('does not regress status when POST returns queued after an earlier webhook already advanced state', function (): void {
    Queue::fake();

    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
    ]);

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Fast webhook race',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    // Webhook arrives first with processing state
    $processingPayload = ProviderGeneration::fromArray(sampleProviderGenerationPayload([
        'id' => 'gen_race_001',
        'status' => 'processing',
        'size' => '1024x1024',
        'quality' => 'low',
        'metadata' => ['local_generation_id' => $generation->id],
        'started_at' => '2026-11-04T14:03:13Z',
    ]));
    app(SyncGenerationState::class)->execute($generation, $processingPayload);

    // Late POST response returns queued
    $queuedPayload = ProviderGeneration::fromArray(sampleProviderGenerationPayload([
        'id' => 'gen_race_001',
        'status' => 'queued',
        'size' => '1024x1024',
        'quality' => 'low',
        'metadata' => ['local_generation_id' => $generation->id],
    ]));
    $after = app(SyncGenerationState::class)->execute($generation->fresh(), $queuedPayload);

    expect($after->status)->toBe(GenerationStatus::Processing)
        ->and($after->provider_id)->toBe('gen_race_001');
});
