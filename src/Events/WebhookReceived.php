<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Events;

/**
 * One verified webhook delivery, ready for a Laravel listener or job.
 */
final class WebhookReceived
{
    /**
     * @param  array<string, mixed>|null  $payload  JSON body decoded as an array, or null for a non-JSON body
     * @param  array<string, list<string|null>>  $headers
     */
    public function __construct(
        public readonly string $deliveryId,
        public readonly string $rawBody,
        public readonly ?array $payload,
        public readonly array $headers,
        public readonly string $receivedAt,
    ) {}

    public function data(string $key, mixed $default = null): mixed
    {
        return is_array($this->payload) ? ($this->payload[$key] ?? $default) : $default;
    }
}
