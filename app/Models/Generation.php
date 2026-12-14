<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $retried_from_id
 * @property string|null $provider_id
 * @property string $request_idempotency_key
 * @property GenerationStatus $status
 * @property string $prompt
 * @property int $prompt_char_count
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property array<int, string> $reference_images
 * @property int $estimated_provider_cost_nanodollars
 * @property int $estimated_billed_cost_nanodollars
 * @property int $max_provider_cost_nanodollars
 * @property int $held_cost_nanodollars
 * @property int|null $provider_cost_nanodollars
 * @property int|null $billed_cost_nanodollars
 * @property array<string, string>|null $rates_snapshot
 * @property array<string, int>|null $usage_snapshot
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $settled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'user_id',
    'retried_from_id',
    'provider_id',
    'request_idempotency_key',
    'status',
    'prompt',
    'prompt_char_count',
    'size',
    'quality',
    'reference_images',
    'estimated_provider_cost_nanodollars',
    'estimated_billed_cost_nanodollars',
    'max_provider_cost_nanodollars',
    'held_cost_nanodollars',
    'provider_cost_nanodollars',
    'billed_cost_nanodollars',
    'rates_snapshot',
    'usage_snapshot',
    'image_url',
    'image_url_expires_at',
    'error_code',
    'error_message',
    'submitted_at',
    'started_at',
    'completed_at',
    'settled_at',
])]
class Generation extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'prompt_char_count' => 'integer',
            'reference_images' => 'array',
            'estimated_provider_cost_nanodollars' => 'integer',
            'estimated_billed_cost_nanodollars' => 'integer',
            'max_provider_cost_nanodollars' => 'integer',
            'held_cost_nanodollars' => 'integer',
            'provider_cost_nanodollars' => 'integer',
            'billed_cost_nanodollars' => 'integer',
            'rates_snapshot' => 'array',
            'usage_snapshot' => 'array',
            'image_url_expires_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function retriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retried_from_id');
    }

    /**
     * @return HasMany<CreditLedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CreditLedgerEntry::class);
    }

    public function estimatedBilledCost(): Money
    {
        return Money::fromNanodollars((int) $this->estimated_billed_cost_nanodollars);
    }

    public function heldCost(): Money
    {
        return Money::fromNanodollars((int) $this->held_cost_nanodollars);
    }

    public function providerCost(): ?Money
    {
        return $this->provider_cost_nanodollars !== null
            ? Money::fromNanodollars((int) $this->provider_cost_nanodollars)
            : null;
    }

    public function billedCost(): ?Money
    {
        return $this->billed_cost_nanodollars !== null
            ? Money::fromNanodollars((int) $this->billed_cost_nanodollars)
            : null;
    }

    public function isImageExpired(?CarbonImmutable $at = null): bool
    {
        if ($this->image_url_expires_at === null) {
            return false;
        }

        return $this->image_url_expires_at->lessThanOrEqualTo($at ?? CarbonImmutable::now('UTC'));
    }
}
