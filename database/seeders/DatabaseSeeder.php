<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Billing\TopUpCredits;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $topUp = app(TopUpCredits::class);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@pixelforge.local'],
            [
                'name' => 'Studio Operator',
                'password' => Hash::make('password'),
            ],
        );

        if (! $admin->is_admin) {
            $admin->is_admin = true;
            $admin->save();
        }

        $topUp->execute(
            user: $admin,
            amount: Money::fromDollars(25),
            idempotencyKey: 'seed:admin:initial',
            description: 'Initial seeded operator credits',
        );

        $creator = User::query()->firstOrCreate(
            ['email' => 'creator@pixelforge.local'],
            [
                'name' => 'Demo Creator',
                'password' => Hash::make('password'),
            ],
        );

        $topUp->execute(
            user: $creator,
            amount: Money::fromDollars(10),
            idempotencyKey: 'seed:creator:initial',
            description: 'Initial seeded creator credits',
        );
    }
}
