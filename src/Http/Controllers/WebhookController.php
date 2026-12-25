<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Webhookery\Laravel\Exceptions\InvalidWebhookException;
use Webhookery\Laravel\Exceptions\WebhookNotConfiguredException;
use Webhookery\Laravel\WebhookeryManager;

/**
 * The route registered by the package: receives, verifies and acknowledges.
 */
final class WebhookController
{
    public function __construct(private readonly WebhookeryManager $webhooks) {}

    public function __invoke(Request $request): Response
    {
        try {
            $this->webhooks->receive($request);

            return response()->noContent();
        } catch (WebhookNotConfiguredException) {
            return response()->json(['error' => 'not_configured'], 503);
        } catch (InvalidWebhookException $exception) {
            return response()->json(['error' => $exception->reason], 400);
        }
    }
}
