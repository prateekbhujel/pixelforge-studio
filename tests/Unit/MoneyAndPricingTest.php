<?php

declare(strict_types=1);

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\PricingCatalog;
use App\Services\Pixelforge\Data\TokenRates;
use App\Services\Pixelforge\Data\TokenUsage;
use App\Services\Pixelforge\PricingService;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('performs exact integer nanodollar parsing, arithmetic, markup, and formatting without floats', function (): void {
    $a = Money::fromDecimalString('0.046125000');
    $b = Money::fromDecimalString('0.122955000');
    $sum = $a->add($b);

    expect($a->nanodollars())->toBe(46_125_000)
        ->and($sum->nanodollars())->toBe(169_080_000)
        ->and($sum->toDecimalString())->toBe('0.169080000')
        ->and($sum->toExactUsdString())->toBe('$0.169080000')
        ->and($sum->toDisplayUsdString(2, 6))->toBe('$0.16908');

    $billed = $sum->applyMarkupPercent(25);
    expect($billed->nanodollars())->toBe(211_350_000)
        ->and($billed->toExactUsdString())->toBe('$0.211350000')
        ->and($billed->subtract($sum)->nanodollars())->toBe(42_270_000);

    $negative = Money::fromDecimalString('-0.000001000');
    expect($negative->nanodollars())->toBe(-1_000)
        ->and($negative->toExactUsdString())->toBe('-$0.000001000')
        ->and($negative->toDisplayUsdString(2, 6))->toBe('-$0.000001');

    expect(Money::zero()->toExactUsdString())->toBe('$0.000000000');
});

it('rejects decimal strings exceeding nanodollar precision or invalid formats', function (): void {
    expect(fn (): Money => Money::fromDecimalString('0.0000000001'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): Money => Money::fromDecimalString('1.23e-5'))
        ->toThrow(InvalidArgumentException::class);
});

it('matches the Pixelforge worked example to the exact nanodollar', function (): void {
    $catalog = PricingCatalog::fromArray(samplePricingPayload());
    $pricing = app(PricingService::class);

    $prompt = str_repeat('a', 400);
    $estimate = $pricing->estimate(
        prompt: $prompt,
        size: ImageSize::Landscape,
        quality: ImageQuality::High,
        referenceImages: ['https://example.com/1.png', 'https://example.com/2.png'],
        catalog: $catalog,
    );

    expect($estimate->promptCharCount)->toBe(400)
        ->and($estimate->expectedInputTextTokens)->toBe(100)
        ->and($estimate->maxInputTextTokens)->toBe(115)
        ->and($estimate->inputImageTokens)->toBe(1530)
        ->and($estimate->outputTokens)->toBe(6450)
        ->and($estimate->maxReasoningTokens)->toBe(8000)
        ->and($estimate->maxProviderCost->nanodollars())->toBe(373_875_000)
        ->and($estimate->maxProviderCost->toDecimalString())->toBe('0.373875000')
        ->and($estimate->maxBilledCost->nanodollars())->toBe(467_343_750)
        ->and($estimate->maxBilledCost->toDecimalString())->toBe('0.467343750');
});

it('counts prompt characters by Unicode code points rather than UTF-8 bytes', function (): void {
    $catalog = PricingCatalog::fromArray(samplePricingPayload());
    $pricing = app(PricingService::class);

    // 4 multi-byte emojis = 16 UTF-8 bytes, but strictly 4 Unicode code points = 1 text token
    $emojiPrompt = '🎨🚀🌊🔥';
    expect(strlen($emojiPrompt))->toBe(16)
        ->and(mb_strlen($emojiPrompt, 'UTF-8'))->toBe(4);

    $estimate = $pricing->estimate(
        prompt: $emojiPrompt,
        size: ImageSize::Square,
        quality: ImageQuality::Low,
        referenceImages: [],
        catalog: $catalog,
    );

    expect($estimate->promptCharCount)->toBe(4)
        ->and($estimate->expectedInputTextTokens)->toBe(1)
        ->and($estimate->maxInputTextTokens)->toBe(2);
});

it('calculates settled provider cost from the generation own rates snapshot and matches Pixelforge usage math', function (): void {
    $pricing = app(PricingService::class);

    // Exact usage example from GET /v1/usage docs:
    $usage = TokenUsage::fromArray([
        'input_text_tokens' => 41,
        'input_image_tokens' => 0,
        'output_tokens' => 3300,
        'reasoning_tokens' => 2950,
        'total_tokens' => 6291,
    ]);

    $rates = TokenRates::fromArray([
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ]);

    $providerCost = $pricing->calculateProviderCost($usage, $rates);
    expect($providerCost->toDecimalString())->toBe('0.169080000');

    // Different historical rates snapshot on an older generation
    $olderRates = TokenRates::fromArray([
        'input_text_tokens' => '10.00',
        'input_image_tokens' => '20.00',
        'output_tokens' => '80.00',
        'reasoning_tokens' => '25.00',
    ]);

    $olderCost = $pricing->calculateProviderCost($usage, $olderRates);
    expect($olderCost->nanodollars())->toBe($providerCost->nanodollars() * 2);
});

it('caches live pricing from GET /v1/pricing and falls back to last known pricing during transient outages', function (): void {
    Cache::flush();

    Http::fake([
        '*/pricing' => Http::sequence()
            ->push(samplePricingPayload(), 200)
            ->push(['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']], 503),
    ]);

    $pricing = app(PricingService::class);

    $first = $pricing->current();
    $second = $pricing->current();

    expect($first->rates->outputTokens)->toBe('40.00')
        ->and($second->rates->outputTokens)->toBe('40.00');
    Http::assertSentCount(1);

    // Expire primary cache; service should fetch, fail on 503, and use fallback cache cleanly
    Cache::forget('pixelforge:pricing:current');
    $fallback = $pricing->current();

    expect($fallback->rates->outputTokens)->toBe('40.00');
    Http::assertSentCount(2);
});
