<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

final readonly class WebhookSignatureVerifier
{
    public function __construct(
        private string $secret,
        private int $replayWindowSeconds = 300,
    ) {}

    public function verify(string $rawPayload, ?string $signatureHeader, ?int $now = null): bool
    {
        if ($this->secret === '' || $signatureHeader === null || trim($signatureHeader) === '') {
            return false;
        }

        $parsed = $this->parseHeader($signatureHeader);
        $rawTimestamp = $parsed['t'] ?? '';
        $providedSignature = $parsed['v1'] ?? '';

        if ($rawTimestamp === '' || ! ctype_digit($rawTimestamp) || $providedSignature === '') {
            return false;
        }

        $timestamp = (int) $rawTimestamp;
        $currentTime = $now ?? time();

        if (abs($currentTime - $timestamp) > $this->replayWindowSeconds) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $this->secret);

        return hash_equals($expectedSignature, $providedSignature);
    }

    public function sign(string $rawPayload, int $timestamp): string
    {
        $signature = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $this->secret);

        return "t={$timestamp},v1={$signature}";
    }

    /**
     * @return array<string, string>
     */
    private function parseHeader(string $header): array
    {
        $parts = [];
        foreach (explode(',', $header) as $segment) {
            $trimmedSegment = trim($segment);
            if ($trimmedSegment === '' || ! str_contains($trimmedSegment, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmedSegment, 2);
            $parts[trim($key)] = trim($value);
        }

        return $parts;
    }
}
