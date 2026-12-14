<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LedgerEntryType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $generation_id
 * @property LedgerEntryType $type
 * @property int $amount_nanodollars
 * @property int $balance_after_nanodollars
 * @property string $idempotency_key
 * @property string $description
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'user_id',
    'generation_id',
    'type',
    'amount_nanodollars',
    'balance_after_nanodollars',
    'idempotency_key',
    'description',
    'metadata',
    'created_at',
])]
class CreditLedgerEntry extends Model
{
    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount_nanodollars' => 'integer',
            'balance_after_nanodollars' => 'integer',
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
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
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    public function amount(): Money
    {
        return Money::fromNanodollars((int) $this->amount_nanodollars);
    }

    public function balanceAfter(): Money
    {
        return Money::fromNanodollars((int) $this->balance_after_nanodollars);
    }
}
