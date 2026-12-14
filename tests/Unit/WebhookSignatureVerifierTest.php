<?php

declare(strict_types=1);

use App\Services\Pixelforge\WebhookSignatureVerifier;

it('verifies valid constant-time HMAC-SHA256 webhook signatures within the 300s replay window', function (): void {
    $verifier = new WebhookSignatureVerifier('whsec_secret_123', 300);
    $payload = '{"id":"evt_123","type":"ping"}';
    $now = 1_762_265_000;

    $validHeader = $verifier->sign($payload, $now - 120);
    expect($verifier->verify($payload, $validHeader, $now))->toBeTrue();

    $edgeHeader = $verifier->sign($payload, $now - 300);
    expect($verifier->verify($payload, $edgeHeader, $now))->toBeTrue();
});

it('rejects replayed timestamps, tampered bodies, wrong secrets, and malformed headers', function (): void {
    $verifier = new WebhookSignatureVerifier('whsec_secret_123', 300);
    $payload = '{"id":"evt_123","type":"ping"}';
    $now = 1_762_265_000;

    // Expired by 1 second past replay window
    $staleHeader = $verifier->sign($payload, $now - 301);
    expect($verifier->verify($payload, $staleHeader, $now))->toBeFalse();

    // Future timestamp beyond replay window
    $futureHeader = $verifier->sign($payload, $now + 301);
    expect($verifier->verify($payload, $futureHeader, $now))->toBeFalse();

    // Tampered payload
    $validHeader = $verifier->sign($payload, $now);
    expect($verifier->verify($payload.' ', $validHeader, $now))->toBeFalse();

    // Wrong secret
    $wrongVerifier = new WebhookSignatureVerifier('whsec_other', 300);
    expect($wrongVerifier->verify($payload, $validHeader, $now))->toBeFalse();

    // Empty secret or malformed headers
    $emptySecretVerifier = new WebhookSignatureVerifier('', 300);
    expect($emptySecretVerifier->verify($payload, $validHeader, $now))->toBeFalse()
        ->and($verifier->verify($payload, null, $now))->toBeFalse()
        ->and($verifier->verify($payload, 'v1=abcdef', $now))->toBeFalse()
        ->and($verifier->verify($payload, 't=notanumber,v1=abcdef', $now))->toBeFalse();
});
