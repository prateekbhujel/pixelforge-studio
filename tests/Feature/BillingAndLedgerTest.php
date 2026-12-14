<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Actions\Generations\CreateGeneration;
use App\Actions\Generations\FailGeneration;
use App\Actions\Generations\RetryGeneration;
use App\Actions\Generations\SettleGeneration;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\LedgerEntryType;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
    ]);
});

it('tops up credits atomically with an append-only ledger entry and rejects tampered amounts', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/credits/top-up', ['amount_usd' => 25])
        ->assertRedirect('/');

    $user->refresh();
    expect($user->balance_nanodollars)->toBe(25_000_000_000)
        ->and(CreditLedgerEntry::query()->where('user_id', $user->id)->count())->toBe(1);

    // Reject negative or arbitrary non-preset dollar amounts
    $this->actingAs($user)
        ->post('/credits/top-up', ['amount_usd' => -50])
        ->assertSessionHasErrors('amount_usd');

    $this->actingAs($user)
        ->post('/credits/top-up', ['amount_usd' => 999999])
        ->assertSessionHasErrors('amount_usd');

    expect($user->fresh()->balance_nanodollars)->toBe(25_000_000_000);
});

it('holds max cost atomically, dispatches SubmitGenerationJob, and blocks insufficient balances', function (): void {
    Queue::fake();

    $poorUser = User::factory()->withBalance(Money::fromDecimalString('0.100000000'))->create();

    $this->actingAs($poorUser)
        ->post('/generations', [
            'prompt' => str_repeat('a', 400),
            'size' => ImageSize::Landscape->value,
            'quality' => ImageQuality::High->value,
            'reference_images' => ['https://example.com/1.png', 'https://example.com/2.png'],
        ])
        ->assertSessionHasErrors('balance');

    expect(Generation::query()->count())->toBe(0)
        ->and($poorUser->fresh()->balance_nanodollars)->toBe(100_000_000);
    Queue::assertNothingPushed();

    $fundedUser = User::factory()->create();
    app(TopUpCredits::class)->execute($fundedUser, Money::fromDollars(5));

    $this->actingAs($fundedUser)
        ->post('/generations', [
            'prompt' => str_repeat('a', 400),
            'size' => ImageSize::Landscape->value,
            'quality' => ImageQuality::High->value,
            'reference_images' => ['https://example.com/1.png', 'https://example.com/2.png'],
        ])
        ->assertRedirect('/');

    $generation = Generation::query()->firstOrFail();
    $fundedUser->refresh();

    // Max billed hold = $0.467343750 = 467_343_750 nanodollars
    expect($generation->status)->toBe(GenerationStatus::PendingSubmission)
        ->and($generation->held_cost_nanodollars)->toBe(467_343_750)
        ->and($fundedUser->balance_nanodollars)->toBe(5_000_000_000 - 467_343_750);

    $ledgerSum = (int) CreditLedgerEntry::query()->where('user_id', $fundedUser->id)->sum('amount_nanodollars');
    expect($ledgerSum)->toBe($fundedUser->balance_nanodollars);

    Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job): bool => $job->generationId === $generation->id);
});

it('settles exact provider cost + 25% markup, releases unused hold, and is idempotent if called twice', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        size: ImageSize::Landscape,
        quality: ImageQuality::High,
        referenceImages: ['https://example.com/style.png'],
    );

    // Exact succeeded payload from Pixelforge docs:
    // input_text=12*5000=60_000, input_image=765*10000=7_650_000, output=6450*40000=258_000_000, reasoning=3184*12500=39_800_000
    // provider_cost = 305_510_000 ($0.305510000), billed (+25%) = 381_887_500 ($0.381887500)
    $providerResult = ProviderGeneration::fromArray(sampleProviderGenerationPayload([
        'status' => 'succeeded',
        'metadata' => ['local_generation_id' => $generation->id],
        'image_url' => 'https://pixelforge.promptedit.dev/images/gen_123.png?sig=abc',
        'image_url_expires_at' => '2026-11-05T14:03:29Z',
        'usage' => [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ],
        'started_at' => '2026-11-04T14:03:13Z',
        'completed_at' => '2026-11-04T14:03:29Z',
    ]));

    $settled = app(SettleGeneration::class)->execute($generation, $providerResult);
    // Calling settle a second time must be a strict no-op
    $settledAgain = app(SettleGeneration::class)->execute($settled, $providerResult);

    $user->refresh();
    $expectedProvider = 305_510_000;
    $expectedBilled = 381_887_500;

    expect($settledAgain->status)->toBe(GenerationStatus::Succeeded)
        ->and($settledAgain->provider_cost_nanodollars)->toBe($expectedProvider)
        ->and($settledAgain->billed_cost_nanodollars)->toBe($expectedBilled)
        ->and($user->balance_nanodollars)->toBe(5_000_000_000 - $expectedBilled);

    $ledgerSum = (int) CreditLedgerEntry::query()->where('user_id', $user->id)->sum('amount_nanodollars');
    $genLedgerSum = (int) CreditLedgerEntry::query()->where('generation_id', $generation->id)->sum('amount_nanodollars');

    expect($ledgerSum)->toBe($user->balance_nanodollars)
        ->and($genLedgerSum)->toBe(-$expectedBilled)
        ->and(CreditLedgerEntry::query()->where('generation_id', $generation->id)->count())->toBe(2);
});

it('refunds 100% of held credits on failure and supports retrying into a linked generation', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'A misty volcano [fail]',
        size: ImageSize::Square,
        quality: ImageQuality::Medium,
    );

    $failed = app(FailGeneration::class)->execute($generation, 'internal_error', 'Provider error');
    // Calling FailGeneration twice must never double-refund
    app(FailGeneration::class)->execute($failed, 'internal_error', 'Provider error');

    $user->refresh();
    expect($failed->status)->toBe(GenerationStatus::Failed)
        ->and($failed->provider_cost_nanodollars)->toBe(0)
        ->and($failed->billed_cost_nanodollars)->toBe(0)
        ->and($user->balance_nanodollars)->toBe(5_000_000_000)
        ->and(CreditLedgerEntry::query()->where('generation_id', $generation->id)->sum('amount_nanodollars'))->toBe(0);

    $retried = app(RetryGeneration::class)->execute($user, $failed);
    expect($retried->id)->not->toBe($failed->id)
        ->and($retried->retried_from_id)->toBe($failed->id)
        ->and($retried->prompt)->toBe($failed->prompt)
        ->and($retried->request_idempotency_key)->not->toBe($failed->request_idempotency_key);
});

it('records a settlement adjustment charge if provider rates rose above held max cost', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $user,
        prompt: 'Short prompt',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    // Provider returns a doubled rate snapshot at creation time
    $higherRateResult = ProviderGeneration::fromArray(sampleProviderGenerationPayload([
        'status' => 'succeeded',
        'size' => '1024x1024',
        'quality' => 'low',
        'metadata' => ['local_generation_id' => $generation->id],
        'rates' => [
            'input_text_tokens' => '10.00',
            'input_image_tokens' => '20.00',
            'output_tokens' => '100.00',
            'reasoning_tokens' => '25.00',
        ],
        'usage' => [
            'input_text_tokens' => 4,
            'input_image_tokens' => 0,
            'output_tokens' => 280,
            'reasoning_tokens' => 500,
            'total_tokens' => 784,
        ],
        'completed_at' => '2026-11-04T14:05:00Z',
    ]));

    $settled = app(SettleGeneration::class)->execute($generation, $higherRateResult);
    $user->refresh();

    $settleEntry = CreditLedgerEntry::query()
        ->where('idempotency_key', "generation:{$generation->id}:settle")
        ->firstOrFail();

    expect($settleEntry->type)->toBe(LedgerEntryType::GenerationSettlementCharge)
        ->and($settleEntry->amount_nanodollars)->toBeLessThan(0)
        ->and($user->balance_nanodollars)->toBe(5_000_000_000 - $settled->billed_cost_nanodollars);
});
