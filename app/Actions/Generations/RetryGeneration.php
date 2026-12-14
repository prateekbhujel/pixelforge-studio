<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use InvalidArgumentException;

final readonly class RetryGeneration
{
    public function __construct(
        private CreateGeneration $createGeneration,
    ) {}

    public function execute(User $user, Generation $generation): Generation
    {
        if ($generation->status !== GenerationStatus::Failed) {
            throw new InvalidArgumentException('Only failed generations can be retried.');
        }

        return $this->createGeneration->execute(
            user: $user,
            prompt: $generation->prompt,
            size: $generation->size,
            quality: $generation->quality,
            referenceImages: $generation->reference_images,
            retriedFromId: $generation->id,
        );
    }
}
