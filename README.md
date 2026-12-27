# webhookery — Laravel SDK

Laravel receiver for **Webhookery**: verify the gateway signature, deduplicate
retries and dispatch a typed `WebhookReceived` event.

A webhook destination signs every forwarded or replayed request with the
destination's signing secret:

```
Webhook-Signature: t=<unix>,v1=<base64 HMAC-SHA256>
Webhook-Id: <stable delivery id>
```

The signature covers `<timestamp>.<raw body>`, with the secret bytes as the
HMAC key. `Webhook-Id` is stable across forwarding retries and new for each
manual replay. The SDK checks both, ignores a delivery already processed, and
hands your application a typed event.

## Requirements

- PHP 8.2+ (PHP 8.3+ for Laravel 13)
- Laravel 12 or 13

## Installation

```bash
composer require creasitenet/webhookery-laravel
```

Laravel discovers the service provider automatically. The facade is available
as `Webhookery`.

## Configuration

```env
WEBHOOKERY_SECRET=the_signing_secret_from_the_destination
# optional
WEBHOOKERY_PATH=webhooks/incoming
WEBHOOKERY_TOLERANCE=300
WEBHOOKERY_IDEMPOTENCY=true
WEBHOOKERY_IDEMPOTENCY_TTL=86400
WEBHOOKERY_IDEMPOTENCY_STORE=redis
```

The secret is the **Signing secret** entered on the destination in Webhookery.
It is a shared value you choose when adding the destination: Webhookery does
not generate, prefix or decode it. Its UTF-8 bytes are the HMAC key exactly as
entered. Use a random value with at least 256 bits of entropy, for example
`openssl rand -hex 32` (64 hex characters, no quoting needed in `.env`), and
put the exact same string here. A random password with comparable entropy is
accepted too; avoid spaces, quotes and shell-special characters. Do not hex-
or base64-decode the value in your application.

It is required: when it is empty, the route answers `503 not_configured` so a
misconfiguration is visible instead of silently accepting unsigned requests.

Publish the config if needed:

```bash
php artisan vendor:publish --tag=webhookery-config
```

The package config key is `webhookery` (`config/webhookery.php`).

## Default route and listener

The package registers `POST /webhooks/incoming` (no CSRF middleware). Change
the path with `WEBHOOKERY_PATH` or disable the route with
`WEBHOOKERY_ROUTE=false` in `config/webhookery.php`.

All you have to do is listen to the event:

```php
use Illuminate\Support\Facades\Event;
use Webhookery\Laravel\Events\WebhookReceived;

Event::listen(WebhookReceived::class, function (WebhookReceived $event): void {
    $event->deliveryId;   // Webhook-Id
    $event->payload;      // JSON body decoded as an array, or null for non-JSON
    $event->rawBody;      // raw body on which the signature was checked
    $event->headers;      // request headers (provider headers are preserved)
    $event->receivedAt;   // ISO 8601 time of reception
    $event->data('event'); // one payload key, null when absent
});
```

The listener runs synchronously during the request. If it throws, Laravel
returns a `500` to the gateway, the delivery id is released from the cache, and
the gateway retry runs the listener again. When it succeeds, the route answers
`204 No Content`; a retry with the same `Webhook-Id` is acknowledged `204`
without dispatching again.

## Custom route

Keep your own path, controller or middleware and use the manager:

```php
use Illuminate\Http\Request;
use Webhookery\Laravel\Facades\Webhookery;

Route::post('/hooks/incoming', function (Request $request) {
    // Verifies the signature, deduplicates Webhook-Id and dispatches WebhookReceived.
    Webhookery::receive($request);

    return response()->noContent();
});
```

`Webhookery::receive($request)` throws `WebhookNotConfiguredException` or
`InvalidWebhookException` (with `reason`: `invalid_signature`,
`missing_delivery_id` or `invalid_delivery_id`). The default controller maps
them to `503` and `400` JSON errors.

To verify only the signature on an existing route, use the middleware alias:

```php
Route::post('/hooks/incoming', MyController::class)->middleware('webhookery.verify');
```

## Responses

| Case | Status | Body |
| --- | --- | --- |
| Accepted or duplicate | `204` | empty |
| Missing or wrong signature, expired timestamp | `400` | `{"error":"invalid_signature"}` |
| Missing `Webhook-Id` | `400` | `{"error":"missing_delivery_id"}` |
| Delivery id too long | `400` | `{"error":"invalid_delivery_id"}` |
| Secret not configured | `503` | `{"error":"not_configured"}` |
| Listener throws | `500` | Laravel error response; delivery id released |

## Idempotency

- The key is `webhookery.delivery.` followed by the SHA-256 of `Webhook-Id`.
- The key is claimed atomically with `Cache::add()` before listeners run.
- On success it is marked processed for `idempotency.ttl` seconds (24 h by
  default).
- On listener failure it is forgotten so a gateway retry can process it.
- Set `WEBHOOKERY_IDEMPOTENCY=false` to disable deduplication, or choose a
  cache store with `WEBHOOKERY_IDEMPOTENCY_STORE`.

Use a shared cache store (Redis, database, memcached) when the application has
several servers.

## Signature verification

`SignatureVerifier` is usable on its own:

```php
use Webhookery\Laravel\Signatures\SignatureVerifier;

$verifier = new SignatureVerifier('the_signing_secret', toleranceSeconds: 300);
$valid = $verifier->verify($signatureHeader, $rawBody);
```

It parses `t` and every `v1` value, rejects timestamps outside the tolerance,
decodes base64 strictly and compares the HMAC in constant time.

The gateway delivery signature authenticates the gateway. Original provider
headers (for example `Stripe-Signature`) are forwarded and remain available in
`$event->headers`; verify them separately if your application needs to prove
the original provider signature as well.

## Local development

Clone the repository and run the tests:

```bash
composer install
vendor/bin/phpunit
```

## License

MIT. See [LICENSE](LICENSE).
