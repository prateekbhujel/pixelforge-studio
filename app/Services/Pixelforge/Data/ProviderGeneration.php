<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class ProviderGeneration
{
    /**
     * @param  array<int, string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public string $prompt,
        public ImageSize $size,
        public ImageQuality $quality,
        public array $referenceImages,
        public array $metadata,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?TokenUsage $usage,
        public TokenRates $rates,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
        public bool $idempotentReplayed = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, bool $idempotentReplayed = false): self
    {
        $id = $data['id'] ?? null;
        $statusRaw = $data['status'] ?? null;
        $prompt = $data['prompt'] ?? null;
        $sizeRaw = $data['size'] ?? null;
        $qualityRaw = $data['quality'] ?? null;

        if (
            ! is_string($id) || $id === ''
            || ! is_string($statusRaw)
            || ! is_string($prompt)
            || ! is_string($sizeRaw)
            || ! is_string($qualityRaw)
            || ! isset($data['rates']) || ! is_array($data['rates'])
        ) {
            throw new InvalidArgumentException('Invalid Pixelforge generation object payload.');
        }

        $status = GenerationStatus::tryFrom($statusRaw);
        $size = ImageSize::tryFrom($sizeRaw);
        $quality = ImageQuality::tryFrom($qualityRaw);

        if ($status === null || $size === null || $quality === null) {
            throw new InvalidArgumentException('Unexpected enum value in Pixelforge generation payload.');
        }

        $referenceImages = [];
        if (isset($data['reference_images']) && is_array($data['reference_images'])) {
            foreach ($data['reference_images'] as $url) {
                if (is_string($url)) {
                    $referenceImages[] = $url;
                }
            }
        }

        $metadata = [];
        if (isset($data['metadata']) && is_array($data['metadata'])) {
            foreach ($data['metadata'] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $metadata[$key] = $value;
                }
            }
        }

        $errorCode = null;
        $errorMessage = null;
        if (isset($data['error']) && is_array($data['error'])) {
            $errorCode = is_string($data['error']['code'] ?? null) ? $data['error']['code'] : null;
            $errorMessage = is_string($data['error']['message'] ?? null) ? $data['error']['message'] : null;
        }

        return new self(
            id: $id,
            status: $status,
            prompt: $prompt,
            size: $size,
            quality: $quality,
            referenceImages: $referenceImages,
            metadata: $metadata,
            imageUrl: is_string($data['image_url'] ?? null) ? $data['image_url'] : null,
            imageUrlExpiresAt: self::parseUtcTimestamp($data['image_url_expires_at'] ?? null),
            usage: isset($data['usage']) && is_array($data['usage']) ? TokenUsage::fromArray($data['usage']) : null,
            rates: TokenRates::fromArray($data['rates']),
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            createdAt: self::parseUtcTimestamp($data['created_at'] ?? null),
            startedAt: self::parseUtcTimestamp($data['started_at'] ?? null),
            completedAt: self::parseUtcTimestamp($data['completed_at'] ?? null),
            idempotentReplayed: $idempotentReplayed,
        );
    }

    public function localGenerationId(): ?string
    {
        $value = $this->metadata['local_generation_id'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function parseUtcTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }
}
