<?php

declare(strict_types=1);

namespace Webhookery\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Webhookery\Laravel\Http\Controllers\WebhookController;
use Webhookery\Laravel\Http\Middleware\VerifyWebhookSignature;
use Webhookery\Laravel\Signatures\SignatureVerifier;

final class WebhookeryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/webhookery.php', 'webhookery');

        $this->app->singleton(SignatureVerifier::class, static function (): SignatureVerifier {
            return new SignatureVerifier(
                secret: (string) config('webhookery.secret'),
                toleranceSeconds: (int) config('webhookery.tolerance'),
            );
        });

        $this->app->singleton(WebhookeryManager::class, static function ($app): WebhookeryManager {
            return new WebhookeryManager(
                verifier: $app->make(SignatureVerifier::class),
                events: $app->make(Dispatcher::class),
                cache: $app->make(CacheFactory::class),
                signatureHeader: (string) config('webhookery.signature_header'),
                deliveryHeader: (string) config('webhookery.delivery_header'),
                idempotencyEnabled: (bool) config('webhookery.idempotency.enabled'),
                idempotencyStore: config('webhookery.idempotency.store'),
                idempotencyTtl: (int) config('webhookery.idempotency.ttl'),
                idempotencyPrefix: (string) config('webhookery.idempotency.prefix'),
            );
        });

        $this->app->alias(WebhookeryManager::class, 'webhookery');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/webhookery.php' => config_path('webhookery.php'),
            ], 'webhookery-config');
        }

        if (! config('webhookery.enabled')) {
            return;
        }

        /** @var Router $router */
        $router = $this->app->make('router');
        $router->aliasMiddleware('webhookery.verify', VerifyWebhookSignature::class);

        if (! config('webhookery.route.enabled', true)) {
            return;
        }

        $path = trim((string) config('webhookery.path', 'webhooks/incoming'), '/');
        if ($path === '') {
            return;
        }

        $router->post($path, WebhookController::class)
            ->middleware((array) config('webhookery.route.middleware', []))
            ->name('webhookery.incoming');
    }
}
