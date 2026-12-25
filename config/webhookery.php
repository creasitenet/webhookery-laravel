<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enable the SDK
    |--------------------------------------------------------------------------
    |
    | When disabled, the package registers neither its route nor its middleware.
    | The manager stays available for a custom integration.
    |
    */

    'enabled' => (bool) env('WEBHOOKERY_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Incoming route
    |--------------------------------------------------------------------------
    |
    | The package registers `POST /{path}` and dispatches WebhookReceived after
    | the signature and delivery id have been checked. No CSRF middleware is
    | attached; add your own middleware in `route.middleware` if needed.
    |
    */

    'path' => trim((string) env('WEBHOOKERY_PATH', 'webhooks/incoming'), '/'),

    /*
    |--------------------------------------------------------------------------
    | Signing secret
    |--------------------------------------------------------------------------
    |
    | The "Signing secret" set on the webhook destination. Required: requests
    | are refused with 503 when it is empty. Treat it like a password.
    |
    */

    'secret' => (string) env('WEBHOOKERY_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Signature verification
    |--------------------------------------------------------------------------
    |
    | The gateway sends `Webhook-Signature: t=<unix>,v1=<base64 HMAC>` where
    | the signed content is `<timestamp>.<raw body>` and the key is the UTF-8
    | bytes of the signing secret. `tolerance` is in seconds.
    |
    */

    'signature_header' => 'Webhook-Signature',
    'delivery_header' => 'Webhook-Id',
    'tolerance' => max(0, (int) env('WEBHOOKERY_TOLERANCE', 300)),

    'route' => [
        'enabled' => (bool) env('WEBHOOKERY_ROUTE', true),
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Idempotency
    |--------------------------------------------------------------------------
    |
    | A gateway retry keeps the same Webhook-Id. The first successful delivery
    | dispatches the event; the following ones are acknowledged without
    | dispatching again. A failed listener releases the id so the retry can
    | run. `store` = null uses Laravel's default cache store.
    |
    */

    'idempotency' => [
        'enabled' => (bool) env('WEBHOOKERY_IDEMPOTENCY', true),
        'store' => env('WEBHOOKERY_IDEMPOTENCY_STORE') ?: null,
        'ttl' => max(1, (int) env('WEBHOOKERY_IDEMPOTENCY_TTL', 86400)),
        'prefix' => 'webhookery.delivery.',
    ],

];
