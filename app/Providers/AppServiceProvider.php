<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Generation;
use App\Policies\GenerationPolicy;
use App\Services\Pixelforge\HttpPixelforgeClient;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PricingService;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PixelforgeClient::class, function (): PixelforgeClient {
            return new HttpPixelforgeClient(
                http: $this->app->make(HttpFactory::class),
                baseUrl: (string) config('services.pixelforge.base_url'),
                apiKey: (string) config('services.pixelforge.api_key'),
                timeoutSeconds: (int) config('services.pixelforge.timeout_seconds', 15),
            );
        });

        $this->app->bind(PricingService::class, function (): PricingService {
            return new PricingService(
                client: $this->app->make(PixelforgeClient::class),
                cache: $this->app->make(CacheRepository::class),
                cacheTtlSeconds: (int) config('services.pixelforge.pricing_cache_ttl_seconds', 300),
                markupPercent: (int) config('services.pixelforge.markup_percent', 25),
            );
        });

        $this->app->bind(WebhookSignatureVerifier::class, function (): WebhookSignatureVerifier {
            return new WebhookSignatureVerifier(
                secret: (string) config('services.pixelforge.webhook_secret'),
                replayWindowSeconds: (int) config('services.pixelforge.webhook_replay_window_seconds', 300),
            );
        });
    }

    public function boot(): void
    {
        Gate::policy(Generation::class, GenerationPolicy::class);

        RateLimiter::for('generations.store', function (Request $request): Limit {
            $key = $request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });

        RateLimiter::for('credits.top-up', function (Request $request): Limit {
            $key = $request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('pixelforge-webhooks', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('auth.login', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });
    }
}
