<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\TopUpCredits;
use App\Http\Requests\TopUpCreditsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class CreditController
{
    public function store(
        TopUpCreditsRequest $request,
        TopUpCredits $topUpCredits,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $amount = $request->amount();

        $topUpCredits->execute($user, $amount);

        return redirect()
            ->route('studio.index')
            ->with('success', "Added {$amount->toDisplayUsdString(2, 2)} in simulated credits.");
    }
}
