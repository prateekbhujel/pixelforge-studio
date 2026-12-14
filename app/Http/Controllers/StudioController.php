<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\TopUpCreditsRequest;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PricingService;
use App\Support\GenerationPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class StudioController
{
    public function index(Request $request, PricingService $pricingService): Response
    {
        /** @var User $user */
        $user = $request->user();

        $pricingData = null;
        $pricingError = null;

        try {
            $catalog = $pricingService->current();
            $pricingData = $catalog->toFrontendArray($pricingService->markupPercent());
        } catch (Throwable $exception) {
            $pricingError = $exception->getMessage();
        }

        return Inertia::render('Studio/Index', [
            'balance' => function () use ($user): array {
                $fresh = User::query()->findOrFail($user->id);
                $money = $fresh->balance();

                return [
                    'nanodollars' => $money->nanodollars(),
                    'display' => $money->toDisplayUsdString(2, 6),
                    'exact' => $money->toExactUsdString(),
                ];
            },
            'generations' => function () use ($user): array {
                return Generation::query()
                    ->where('user_id', $user->id)
                    ->latest('created_at')
                    ->limit(50)
                    ->get()
                    ->map(static fn (Generation $generation): array => GenerationPresenter::toArray($generation))
                    ->values()
                    ->all();
            },
            'pricing' => $pricingData,
            'pricingError' => $pricingError,
            'options' => [
                'sizes' => array_map(
                    static fn (ImageSize $size): array => [
                        'value' => $size->value,
                        'label' => $size->label(),
                        'aspect' => $size->aspectRatio(),
                    ],
                    ImageSize::cases(),
                ),
                'qualities' => array_map(
                    static fn (ImageQuality $quality): array => [
                        'value' => $quality->value,
                        'label' => $quality->label(),
                    ],
                    ImageQuality::cases(),
                ),
                'topUpAmounts' => TopUpCreditsRequest::ALLOWED_DOLLAR_AMOUNTS,
            ],
        ]);
    }
}
