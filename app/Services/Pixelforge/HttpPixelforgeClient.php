<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\PricingCatalog;
use App\Services\Pixelforge\Data\ProviderGeneration;
use App\Services\Pixelforge\Data\UsageReport;
use App\Services\Pixelforge\Exceptions\PixelforgeApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

final readonly class HttpPixelforgeClient implements PixelforgeClient
{
    public function __construct(
        private HttpFactory $http,
        private string $baseUrl,
        private string $apiKey,
        private int $timeoutSeconds = 15,
    ) {}

    public function getPricing(): PricingCatalog
    {
        $response = $this->send(
            fn (): Response => $this->baseRequest()->get('/pricing'),
        );

        return PricingCatalog::fromArray($this->decodeJsonObject($response));
    }

    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function createGeneration(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages,
        array $metadata,
        string $idempotencyKey,
    ): ProviderGeneration {
        $payload = [
            'prompt' => $prompt,
            'size' => $size->value,
            'quality' => $quality->value,
        ];

        if ($referenceImages !== []) {
            $payload['reference_images'] = array_values($referenceImages);
        }

        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post('/generations', $payload),
        );

        $replayed = strtolower((string) $response->header('Idempotent-Replayed')) === 'true';

        return ProviderGeneration::fromArray($this->decodeJsonObject($response), $replayed);
    }

    public function getGeneration(string $providerGenerationId): ProviderGeneration
    {
        $encodedId = rawurlencode($providerGenerationId);

        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->get("/generations/{$encodedId}"),
        );

        return ProviderGeneration::fromArray($this->decodeJsonObject($response));
    }

    public function getUsage(string $startDate, string $endDate): UsageReport
    {
        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->get('/usage', [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]),
        );

        return UsageReport::fromArray($this->decodeJsonObject($response));
    }

    private function baseRequest(): PendingRequest
    {
        return $this->http
            ->baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds);
    }

    private function authenticatedRequest(): PendingRequest
    {
        if ($this->apiKey === '') {
            throw new PixelforgeApiException(
                message: 'Pixelforge API key is not configured.',
                statusCode: 401,
                errorType: 'authentication_error',
                errorCode: 'invalid_api_key',
            );
        }

        return $this->baseRequest()->withToken($this->apiKey);
    }

    /**
     * @param  callable(): Response  $callback
     */
    private function send(callable $callback): Response
    {
        try {
            $response = $callback();
        } catch (ConnectionException $exception) {
            throw new PixelforgeApiException(
                message: 'Could not reach Pixelforge API: '.$exception->getMessage(),
                statusCode: 0,
                errorType: 'connection_error',
                errorCode: 'connection_error',
                previous: $exception,
            );
        }

        if ($response->failed()) {
            $this->throwApiException($response);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(Response $response): array
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw new PixelforgeApiException(
                message: 'Pixelforge API returned an invalid JSON body.',
                statusCode: $response->status(),
                errorType: 'api_error',
                errorCode: 'invalid_response',
            );
        }

        return $decoded;
    }

    private function throwApiException(Response $response): never
    {
        $decoded = $response->json();
        $error = is_array($decoded) && isset($decoded['error']) && is_array($decoded['error'])
            ? $decoded['error']
            : [];

        $type = is_string($error['type'] ?? null) ? $error['type'] : 'api_error';
        $code = is_string($error['code'] ?? null) ? $error['code'] : 'unknown_error';
        $message = is_string($error['message'] ?? null)
            ? $error['message']
            : "Pixelforge API request failed with HTTP {$response->status()}.";

        $validationErrors = [];
        if (isset($error['errors']) && is_array($error['errors'])) {
            foreach ($error['errors'] as $field => $messages) {
                if (is_string($field) && is_array($messages)) {
                    $validationErrors[$field] = array_values(array_filter($messages, 'is_string'));
                }
            }
        }

        throw new PixelforgeApiException(
            message: $message,
            statusCode: $response->status(),
            errorType: $type,
            errorCode: $code,
            retryAfterSeconds: $this->parseRetryAfter($response->header('Retry-After')),
            validationErrors: $validationErrors,
        );
    }

    private function parseRetryAfter(string $header): ?int
    {
        $trimmed = trim($header);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            return max(1, (int) $trimmed);
        }

        try {
            $retryAt = CarbonImmutable::parse($trimmed);
            $seconds = (int) ceil($retryAt->getTimestamp() - CarbonImmutable::now('UTC')->getTimestamp());

            return max(1, $seconds);
        } catch (Throwable) {
            return null;
        }
    }
}
