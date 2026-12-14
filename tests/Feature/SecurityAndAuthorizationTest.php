<?php

declare(strict_types=1);

use App\Actions\Billing\TopUpCredits;
use App\Actions\Generations\CreateGeneration;
use App\Actions\Generations\FailGeneration;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Http::fake([
        '*/pricing' => Http::response(samplePricingPayload(), 200),
    ]);
});

it('validates enums, 4000 Unicode character ceiling, and rejects private or loopback reference URLs', function (): void {
    Queue::fake();

    $user = User::factory()->create();
    app(TopUpCredits::class)->execute($user, Money::fromDollars(25));

    // Invalid size & quality
    $this->actingAs($user)
        ->post('/generations', [
            'prompt' => 'Valid prompt',
            'size' => '2048x2048',
            'quality' => 'ultra',
        ])
        ->assertSessionHasErrors(['size', 'quality']);

    // 4,001 Unicode chars rejected
    $this->actingAs($user)
        ->post('/generations', [
            'prompt' => str_repeat('a', 4001),
            'size' => ImageSize::Square->value,
            'quality' => ImageQuality::Low->value,
        ])
        ->assertSessionHasErrors('prompt');

    // Exactly 4,000 multi-byte emojis (16,000 bytes, 4,000 Unicode chars) accepted
    $this->actingAs($user)
        ->post('/generations', [
            'prompt' => str_repeat('🎨', 4000),
            'size' => ImageSize::Square->value,
            'quality' => ImageQuality::Low->value,
        ])
        ->assertRedirect('/');

    // More than 4 reference URLs rejected
    $this->actingAs($user)
        ->post('/generations', [
            'prompt' => 'Too many references',
            'size' => ImageSize::Square->value,
            'quality' => ImageQuality::Low->value,
            'reference_images' => [
                'https://example.com/1.png',
                'https://example.com/2.png',
                'https://example.com/3.png',
                'https://example.com/4.png',
                'https://example.com/5.png',
            ],
        ])
        ->assertSessionHasErrors('reference_images');

    // Private, loopback, link-local, obfuscated, and non-http(s) URLs rejected
    $blockedUrls = [
        'http://localhost/image.png',
        'http://sub.localhost/image.png',
        'http://127.0.0.1/image.png',
        'http://10.0.0.5/image.png',
        'http://172.16.0.10/image.png',
        'http://192.168.1.50/image.png',
        'http://169.254.169.254/latest/meta-data',
        'http://[::1]/image.png',
        'http://2130706433/image.png',
        'ftp://example.com/image.png',
    ];

    foreach ($blockedUrls as $blockedUrl) {
        $this->actingAs($user)
            ->post('/generations', [
                'prompt' => 'Blocked ref test',
                'size' => ImageSize::Square->value,
                'quality' => ImageQuality::Low->value,
                'reference_images' => [$blockedUrl],
            ])
            ->assertSessionHasErrors('reference_images.0');
    }
});

it('enforces GenerationPolicy so users can only view or retry their own failed generations', function (): void {
    Queue::fake();

    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    app(TopUpCredits::class)->execute($owner, Money::fromDollars(5));
    app(TopUpCredits::class)->execute($otherUser, Money::fromDollars(5));

    $generation = app(CreateGeneration::class)->execute(
        user: $owner,
        prompt: 'Owner generation',
        size: ImageSize::Square,
        quality: ImageQuality::Low,
    );

    // Other user cannot view
    $this->actingAs($otherUser)
        ->getJson("/generations/{$generation->id}")
        ->assertForbidden();

    // Owner can view
    $this->actingAs($owner)
        ->getJson("/generations/{$generation->id}")
        ->assertOk()
        ->assertJsonPath('generation.id', $generation->id);

    // Owner cannot retry while not failed
    $this->actingAs($owner)
        ->post("/generations/{$generation->id}/retry")
        ->assertForbidden();

    // Fail the generation; other user still forbidden, owner allowed
    app(FailGeneration::class)->execute($generation, 'internal_error', 'Failed');

    $this->actingAs($otherUser)
        ->post("/generations/{$generation->id}/retry")
        ->assertForbidden();

    $this->actingAs($owner)
        ->post("/generations/{$generation->id}/retry")
        ->assertRedirect('/');
});

it('enforces EnsureUserIsAdmin middleware on /admin/reports and sets strict security headers', function (): void {
    $regularUser = User::factory()->create();
    $admin = User::factory()->admin()->create();

    // Guest redirected to login
    $this->get('/admin/reports')->assertRedirect('/login');

    // Non-admin receives 403
    $this->actingAs($regularUser)
        ->get('/admin/reports')
        ->assertForbidden();

    // Admin receives 200 with hardened security headers
    $response = $this->actingAs($admin)->get('/admin/reports');
    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'");
});

it('matches Vite scripts to a fresh CSP nonce on each page load', function (): void {
    $first = $this->get('/login')->assertOk();
    $policy = (string) $first->headers->get('Content-Security-Policy');

    expect(preg_match("/script-src 'self' 'nonce-([^']+)';/", $policy, $matches))->toBe(1);
    expect($first->getContent())->toMatch('/<script\b[^>]*\bnonce="'.preg_quote($matches[1], '/').'"/');

    $second = $this->get('/login')->assertOk();
    expect((string) $second->headers->get('Content-Security-Policy'))->not->toContain($matches[1]);
    $second->assertDontSee('nonce="'.$matches[1].'"', false);
});

it('throttles excessive credit top-up requests', function (): void {
    $user = User::factory()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($user)
            ->post('/credits/top-up', ['amount_usd' => 5])
            ->assertRedirect('/');
    }

    $this->actingAs($user)
        ->post('/credits/top-up', ['amount_usd' => 5])
        ->assertTooManyRequests();
});
