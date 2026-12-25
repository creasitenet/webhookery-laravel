<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Webhookery\Laravel\Exceptions\WebhookNotConfiguredException;
use Webhookery\Laravel\WebhookeryManager;

/**
 * Signature check for a custom route. It does not dispatch the event: call
 * Webhookery::receive($request) in your controller when you want the package
 * pipeline, or use the default route.
 */
final class VerifyWebhookSignature
{
    public function __construct(private readonly WebhookeryManager $webhooks) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (! $this->webhooks->isConfigured()) {
                throw new WebhookNotConfiguredException;
            }
        } catch (WebhookNotConfiguredException) {
            return response()->json(['error' => 'not_configured'], 503);
        }

        if (! $this->webhooks->verify($request)) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        return $next($request);
    }
}
