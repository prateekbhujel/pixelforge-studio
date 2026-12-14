<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Actions\Generations\RetryGeneration;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Exceptions\PixelforgeApiException;
use App\Support\GenerationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class GenerationController
{
    public function store(
        StoreGenerationRequest $request,
        CreateGeneration $createGeneration,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $createGeneration->execute(
                user: $user,
                prompt: $request->promptText(),
                size: $request->imageSize(),
                quality: $request->imageQuality(),
                referenceImages: $request->referenceImages(),
            );
        } catch (InsufficientCreditsException $exception) {
            return back()->withErrors(['balance' => $exception->getMessage()]);
        } catch (PixelforgeApiException $exception) {
            return back()->withErrors(['prompt' => 'Pricing service unavailable: '.$exception->getMessage()]);
        }

        return redirect()->route('studio.index');
    }

    public function show(Request $request, Generation $generation): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $generation);

        return response()->json([
            'generation' => GenerationPresenter::toArray($generation),
        ]);
    }

    public function retry(
        Request $request,
        Generation $generation,
        RetryGeneration $retryGeneration,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize('retry', $generation);

        try {
            $retryGeneration->execute($user, $generation);
        } catch (InsufficientCreditsException $exception) {
            return back()->withErrors(['balance' => $exception->getMessage()]);
        } catch (PixelforgeApiException $exception) {
            return back()->withErrors(['prompt' => 'Pricing service unavailable: '.$exception->getMessage()]);
        }

        return redirect()->route('studio.index');
    }
}
