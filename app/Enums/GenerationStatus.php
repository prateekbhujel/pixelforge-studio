<?php

declare(strict_types=1);

namespace App\Enums;

enum GenerationStatus: string
{
    case PendingSubmission = 'pending_submission';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    public function isActive(): bool
    {
        return ! $this->isTerminal();
    }

    public function rank(): int
    {
        return match ($this) {
            self::PendingSubmission => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this->isTerminal() || $this === $next) {
            return false;
        }

        return $next->rank() > $this->rank();
    }

    public function label(): string
    {
        return match ($this) {
            self::PendingSubmission => 'Submitting',
            self::Queued => 'Queued',
            self::Processing => 'Processing',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }
}
