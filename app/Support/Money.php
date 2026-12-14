<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final readonly class Money
{
    public const int NANODOLLARS_PER_USD = 1_000_000_000;

    private const int SCALE_DIGITS = 9;

    public function __construct(
        private int $nanodollars,
    ) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromNanodollars(int $nanodollars): self
    {
        return new self($nanodollars);
    }

    public static function fromDollars(int $dollars): self
    {
        $maxDollars = intdiv(PHP_INT_MAX, self::NANODOLLARS_PER_USD);
        if ($dollars > $maxDollars || $dollars < -$maxDollars) {
            throw new InvalidArgumentException("Dollar amount [{$dollars}] overflows 64-bit nanodollar range.");
        }

        return new self($dollars * self::NANODOLLARS_PER_USD);
    }

    public static function fromDecimalString(string $usd): self
    {
        $trimmed = trim($usd);
        if (! preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $trimmed, $matches)) {
            throw new InvalidArgumentException("Invalid USD decimal string [{$usd}].");
        }

        $negative = $matches[1] === '-';
        $wholePart = $matches[2];
        $fractionalPart = $matches[3] ?? '';

        if (strlen($fractionalPart) > self::SCALE_DIGITS) {
            $overflowDigits = substr($fractionalPart, self::SCALE_DIGITS);
            if (trim($overflowDigits, '0') !== '') {
                throw new InvalidArgumentException("USD string [{$usd}] exceeds 9 decimal places of nanodollar precision.");
            }
            $fractionalPart = substr($fractionalPart, 0, self::SCALE_DIGITS);
        }

        $paddedFraction = str_pad($fractionalPart, self::SCALE_DIGITS, '0', STR_PAD_RIGHT);
        $wholeInt = (int) $wholePart;
        $fractionInt = (int) $paddedFraction;

        $maxWhole = intdiv(PHP_INT_MAX, self::NANODOLLARS_PER_USD);
        if ($wholeInt > $maxWhole) {
            throw new InvalidArgumentException("USD string [{$usd}] overflows 64-bit nanodollar range.");
        }

        $total = ($wholeInt * self::NANODOLLARS_PER_USD) + $fractionInt;

        return new self($negative ? -$total : $total);
    }

    public static function fromTokensAtRatePerMillion(int $tokens, string $usdPerMillionTokens): self
    {
        if ($tokens < 0) {
            throw new InvalidArgumentException("Token count [{$tokens}] cannot be negative.");
        }

        if ($tokens === 0) {
            return self::zero();
        }

        $rateNanoPerMillion = self::fromDecimalString($usdPerMillionTokens)->nanodollars();
        if ($rateNanoPerMillion < 0) {
            throw new InvalidArgumentException("Token rate [{$usdPerMillionTokens}] cannot be negative.");
        }

        $nanoPerTokenWhole = intdiv($rateNanoPerMillion, 1_000_000);
        $nanoPerTokenRemainder = $rateNanoPerMillion % 1_000_000;

        $cost = $tokens * $nanoPerTokenWhole;
        if ($nanoPerTokenRemainder > 0) {
            $cost += intdiv(($tokens * $nanoPerTokenRemainder) + 500_000, 1_000_000);
        }

        return new self($cost);
    }

    public function nanodollars(): int
    {
        return $this->nanodollars;
    }

    public function add(self $other): self
    {
        return new self($this->nanodollars + $other->nanodollars);
    }

    public function subtract(self $other): self
    {
        return new self($this->nanodollars - $other->nanodollars);
    }

    public function negate(): self
    {
        return new self(-$this->nanodollars);
    }

    public function abs(): self
    {
        return new self(abs($this->nanodollars));
    }

    public function applyMarkupPercent(int $percent): self
    {
        if ($percent < 0) {
            throw new InvalidArgumentException("Markup percent [{$percent}] cannot be negative.");
        }

        if ($this->nanodollars < 0) {
            throw new InvalidArgumentException('Cannot apply markup to a negative amount.');
        }

        if ($this->nanodollars === 0 || $percent === 0) {
            return $this;
        }

        $wholeMarkup = intdiv($this->nanodollars, 100) * $percent;
        $remainder = ($this->nanodollars % 100) * $percent;
        $markup = $wholeMarkup + intdiv($remainder + 99, 100);

        return new self($this->nanodollars + $markup);
    }

    public function isZero(): bool
    {
        return $this->nanodollars === 0;
    }

    public function isPositive(): bool
    {
        return $this->nanodollars > 0;
    }

    public function isNegative(): bool
    {
        return $this->nanodollars < 0;
    }

    public function greaterThan(self $other): bool
    {
        return $this->nanodollars > $other->nanodollars;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->nanodollars >= $other->nanodollars;
    }

    public function lessThan(self $other): bool
    {
        return $this->nanodollars < $other->nanodollars;
    }

    public function equals(self $other): bool
    {
        return $this->nanodollars === $other->nanodollars;
    }

    public function toDecimalString(int $scale = self::SCALE_DIGITS): string
    {
        if ($scale < 0 || $scale > self::SCALE_DIGITS) {
            throw new InvalidArgumentException("Decimal scale [{$scale}] must be between 0 and 9.");
        }

        $negative = $this->nanodollars < 0;
        $absolute = abs($this->nanodollars);

        $whole = intdiv($absolute, self::NANODOLLARS_PER_USD);
        $fraction = str_pad((string) ($absolute % self::NANODOLLARS_PER_USD), self::SCALE_DIGITS, '0', STR_PAD_LEFT);

        $sign = $negative ? '-' : '';
        if ($scale === 0) {
            return "{$sign}{$whole}";
        }

        $sliced = substr($fraction, 0, $scale);

        return "{$sign}{$whole}.{$sliced}";
    }

    public function toExactUsdString(): string
    {
        $negative = $this->nanodollars < 0;
        $unsigned = $this->abs()->toDecimalString(self::SCALE_DIGITS);

        return $negative ? "-\${$unsigned}" : "\${$unsigned}";
    }

    public function toDisplayUsdString(int $minDecimals = 2, int $maxDecimals = 6): string
    {
        if ($minDecimals < 0 || $maxDecimals > self::SCALE_DIGITS || $minDecimals > $maxDecimals) {
            throw new InvalidArgumentException('Invalid display decimal bounds.');
        }

        $negative = $this->nanodollars < 0;
        $absolute = abs($this->nanodollars);
        $whole = number_format(intdiv($absolute, self::NANODOLLARS_PER_USD), 0, '.', ',');
        $fractionFull = str_pad((string) ($absolute % self::NANODOLLARS_PER_USD), self::SCALE_DIGITS, '0', STR_PAD_LEFT);

        $trimmed = rtrim($fractionFull, '0');
        $decimals = max($minDecimals, min($maxDecimals, strlen($trimmed)));
        $fraction = substr($fractionFull, 0, $decimals);

        $formatted = $decimals > 0 ? "{$whole}.{$fraction}" : $whole;

        return $negative ? "-\${$formatted}" : "\${$formatted}";
    }
}
