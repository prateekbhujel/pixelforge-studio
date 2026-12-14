<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\LedgerEntryType;
use App\Models\CreditLedgerEntry;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class TopUpCredits
{
    public function execute(
        User $user,
        Money $amount,
        ?string $idempotencyKey = null,
        string $description = 'Simulated credit purchase',
    ): CreditLedgerEntry {
        if (! $amount->isPositive()) {
            throw new InvalidArgumentException('Credit top-up amount must be positive.');
        }

        $key = $idempotencyKey !== null && $idempotencyKey !== ''
            ? $idempotencyKey
            : 'top_up:'.Str::uuid()->toString();

        return DB::transaction(function () use ($user, $amount, $key, $description): CreditLedgerEntry {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = CreditLedgerEntry::query()
                ->where('idempotency_key', $key)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $newBalance = $lockedUser->balance_nanodollars + $amount->nanodollars();
            $lockedUser->balance_nanodollars = $newBalance;
            $lockedUser->save();

            return CreditLedgerEntry::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => null,
                'type' => LedgerEntryType::CreditTopUp,
                'amount_nanodollars' => $amount->nanodollars(),
                'balance_after_nanodollars' => $newBalance,
                'idempotency_key' => $key,
                'description' => $description,
                'metadata' => [
                    'amount_usd' => $amount->toDecimalString(),
                ],
                'created_at' => CarbonImmutable::now('UTC'),
            ]);
        });
    }
}
