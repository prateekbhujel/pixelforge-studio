<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Generations\SyncGenerationState;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PixelforgeWebhookController
{
    public function __invoke(
        Request $request,
        WebhookSignatureVerifier $verifier,
        SyncGenerationState $syncGenerationState,
    ): Response {
        $rawPayload = $request->getContent();

        if (! $verifier->verify($rawPayload, $request->header('Pixelforge-Signature'))) {
            abort(400, 'Invalid Pixelforge signature.');
        }

        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            abort(400, 'Invalid JSON webhook payload.');
        }

        $eventType = is_string($decoded['type'] ?? null) ? $decoded['type'] : '';
        if ($eventType === 'ping') {
            return response()->noContent();
        }

        $eventId = is_string($decoded['id'] ?? null) ? $decoded['id'] : '';
        if ($eventId === '' || $eventType === '') {
            abort(400, 'Missing webhook event id or type.');
        }

        $objectData = $decoded['data']['object'] ?? null;
        if (! is_array($objectData)) {
            abort(400, 'Missing webhook event generation object.');
        }

        try {
            $providerGeneration = ProviderGeneration::fromArray($objectData);
        } catch (InvalidArgumentException $exception) {
            abort(400, $exception->getMessage());
        }

        $deliveryAttempt = max(1, (int) $request->header('Pixelforge-Delivery-Attempt', '1'));
        $nowUtc = CarbonImmutable::now('UTC');

        DB::transaction(function () use (
            $eventId,
            $eventType,
            $deliveryAttempt,
            $decoded,
            $providerGeneration,
            $syncGenerationState,
            $nowUtc,
        ): void {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'provider_generation_id' => $providerGeneration->id,
                'delivery_attempt' => $deliveryAttempt,
                'payload' => json_encode($decoded, JSON_THROW_ON_ERROR),
                'received_at' => $nowUtc,
                'created_at' => $nowUtc,
                'updated_at' => $nowUtc,
            ]);

            if ($inserted === 0) {
                return;
            }

            $generation = $this->findMatchingGeneration($providerGeneration);
            if ($generation !== null) {
                $syncGenerationState->execute($generation, $providerGeneration);
            }

            WebhookEvent::query()
                ->where('event_id', $eventId)
                ->update([
                    'processed_at' => CarbonImmutable::now('UTC'),
                    'updated_at' => CarbonImmutable::now('UTC'),
                ]);
        });

        return response()->noContent();
    }

    private function findMatchingGeneration(ProviderGeneration $providerGeneration): ?Generation
    {
        $byProviderId = Generation::query()
            ->where('provider_id', $providerGeneration->id)
            ->first();

        if ($byProviderId !== null) {
            return $byProviderId;
        }

        $localId = $providerGeneration->localGenerationId();
        if ($localId !== null && Str::isUuid($localId)) {
            return Generation::query()->whereKey($localId)->first();
        }

        return null;
    }
}
