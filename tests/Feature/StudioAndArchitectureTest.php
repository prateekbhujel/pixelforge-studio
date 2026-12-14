<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
    ]);
});

it('renders the Studio Inertia page with pricing, options, balance, and generations, and supports partial reloads', function (): void {
    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(25));

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Studio/Index')
            ->where('balance.nanodollars', 25_000_000_000)
            ->where('pricing.markup_percent', 25)
            ->has('generations', 0)
            ->has('options.sizes', 3)
            ->has('options.qualities', 3)
            ->where('options.topUpAmounts', [5, 25, 100]));

    // Verify Inertia partial reload header only evaluates requested props (generations + balance)
    $version = app(HandleInertiaRequests::class)->version(request());
    $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'Studio/Index',
            'X-Inertia-Partial-Data' => 'generations,balance',
        ])
        ->get('/')
        ->assertOk()
        ->assertJsonStructure(['props' => ['generations', 'balance']]);
});

it('contains zero magic methods across all application classes', function (): void {
    $forbidden = ['__get', '__set', '__call', '__callStatic', '__isset', '__unset'];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $contents = file_get_contents($file->getPathname());
        foreach ($forbidden as $method) {
            expect($contents)->not->toMatch('/function\s+'.preg_quote($method, '/').'\s*\(/i');
        }
    }
});
