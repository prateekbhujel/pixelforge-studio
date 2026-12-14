<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Exceptions;

use RuntimeException;
use Throwable;

final class PixelforgeApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $validationErrors
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $errorType,
        public readonly string $errorCode,
        public readonly ?int $retryAfterSeconds = null,
        public readonly array $validationErrors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function isRetryable(): bool
    {
        if ($this->statusCode === 0) {
            return true;
        }

        if ($this->statusCode === 429) {
            return $this->errorCode !== 'daily_limit_exceeded';
        }

        if ($this->statusCode === 503 || $this->statusCode >= 500) {
            return true;
        }

        return false;
    }

    public function isNotFound(): bool
    {
        return $this->statusCode === 404 || $this->errorCode === 'not_found';
    }
}
