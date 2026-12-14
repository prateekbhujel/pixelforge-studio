<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class PublicHttpUrl implements ValidationRule
{
    /**
     * @var list<string>
     */
    private const array BLOCKED_HOST_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.home.arpa',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail("The {$attribute} must be a valid public http(s) URL.");

            return;
        }

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            $fail("The {$attribute} must be a valid public http(s) URL.");

            return;
        }

        $parts = parse_url($value);
        if (! is_array($parts)) {
            $fail("The {$attribute} must be a valid public http(s) URL.");

            return;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            $fail("The {$attribute} must use the http or https protocol.");

            return;
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '') {
            $fail("The {$attribute} must include a valid host.");

            return;
        }

        $host = strtolower(trim($rawHost, '[]'));
        if ($this->isBlockedHostname($host)) {
            $fail("The {$attribute} cannot point to a private, loopback, or local host.");

            return;
        }

        if ($this->isIpLiteral($host)) {
            if (! $this->isPublicIp($host)) {
                $fail("The {$attribute} cannot point to a private, loopback, or reserved IP address.");
            }

            return;
        }

        if ($this->looksLikeEncodedIp($host)) {
            $fail("The {$attribute} cannot use an obfuscated IP address.");

            return;
        }

        if (! str_contains($host, '.')) {
            $fail("The {$attribute} must use a public fully-qualified domain name.");
        }
    }

    private function isBlockedHostname(string $host): bool
    {
        if ($host === 'localhost' || $host === 'localhost.localdomain' || $host === 'ip6-localhost' || $host === 'ip6-loopback') {
            return true;
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function isIpLiteral(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    private function isPublicIp(string $ip): bool
    {
        $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        if (! $public) {
            return false;
        }

        if (str_contains($ip, ':')) {
            $packed = inet_pton($ip);
            if ($packed === false) {
                return false;
            }

            // Reject IPv4-mapped IPv6 addresses (::ffff:a.b.c.d) pointing to private/reserved IPv4
            if (str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
                $ipv4 = inet_ntop(substr($packed, 12, 4));

                return is_string($ipv4)
                    && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            }
        }

        return true;
    }

    private function looksLikeEncodedIp(string $host): bool
    {
        // Reject decimal integer IPs (e.g., 2130706433), hex (0x7f000001), or octal dotted forms (0177.0.0.1)
        if (ctype_digit($host) || str_starts_with($host, '0x')) {
            return true;
        }

        $segments = explode('.', $host);
        if (count($segments) >= 2 && count($segments) <= 4) {
            $allNumericEncoded = true;
            foreach ($segments as $segment) {
                if (! preg_match('/^(?:0x[0-9a-f]+|0[0-7]*|[1-9]\d*)$/i', $segment)) {
                    $allNumericEncoded = false;
                    break;
                }
            }

            if ($allNumericEncoded) {
                return true;
            }
        }

        return false;
    }
}
