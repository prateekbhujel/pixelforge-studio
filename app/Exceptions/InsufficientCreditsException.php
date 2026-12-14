<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Money;
use RuntimeException;

final class InsufficientCreditsException extends RuntimeException
{
    public function __construct(
        public readonly Money $required,
        public readonly Money $available,
    ) {
        parent::__construct(sprintf(
            'Insufficient credits. Maximum hold requires %s, available balance is %s.',
            $required->toDisplayUsdString(2, 6),
            $available->toDisplayUsdString(2, 6),
        ));
    }
}
