<?php

declare(strict_types=1);

namespace Webhookery\Laravel;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;
use Webhookery\Laravel\Events\WebhookReceived;
use Webhookery\Laravel\Exceptions\InvalidWebhookException;
use Webhookery\Laravel\Exceptions\WebhookNotConfiguredException;
use Webhookery\Laravel\Signatures\SignatureVerifier;

/**
 * Receives one gateway delivery: verify the signature, deduplicate retries,
 * then dispatch WebhookReceived.
 *
 * The idempotency key comes from the stable Webhook-Id header. It is claimed
 * atomically before the listeners run. If a listener throws, the key is
 * released so the gateway retry can try again; otherwise the key stays in the
 * cache for the configured TTL.
 */
final class WebhookeryManager
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
        private readonly Dispatcher $events,
        private readonly CacheFactory $cache,
        private readonly string $signatureHeader = 'Webhook-Signature',
        private readonly string $deliveryHeader = 'Webhook-Id',
        private readonly bool $idempotencyEnabled = true,
        private readonly ?string $idempotencyStore = null,
        private readonly int $idempotencyTtl = 86400,
        private readonly string $idempotencyPrefix = 'webhookery.delivery.',
    ) {}

    public function isConfigured(): bool
    {
        return $this->verifier->isConfigured();
    }

    /**
     * Signature check only (no idempotency, no event).
     */
    public function verify(Request $request, ?DateTimeInterface $now = null): bool
    {
        return $this->verifier->verify(
            (string) $request->headers->get($this->signatureHeader, ''),
            $request->getContent(),
            $now,
        );
    }

    /**
     * Verify, deduplicate and dispatch WebhookReceived.
     *
     * Returns true when the event was dispatched, false when this delivery id
     * was already processed.
     *
     * @throws WebhookNotConfiguredException when no signing secret is configured
     * @throws InvalidWebhookException when the signature or delivery id is invalid
     */
    public function receive(Request $request, ?DateTimeInterface $now = null): bool
    {
        if (! $this->isConfigured()) {
            throw new WebhookNotConfiguredException;
        }

        if (! $this->verify($request, $now)) {
            throw new InvalidWebhookException('invalid_signature');
        }

        $deliveryId = trim((string) $request->headers->get($this->deliveryHeader, ''));
        if ($deliveryId === '') {
            throw new InvalidWebhookException('missing_delivery_id');
        }
        if (strlen($deliveryId) > 255) {
            throw new InvalidWebhookException('invalid_delivery_id');
        }

        $rawBody = $request->getContent();
        $decoded = json_decode($rawBody, true);
        $payload = is_array($decoded) ? $decoded : null;

        $event = new WebhookReceived(
            deliveryId: $deliveryId,
            rawBody: $rawBody,
            payload: $payload,
            headers: $request->headers->all(),
            receivedAt: ($now ?? Carbon::now())->format(DATE_ATOM),
        );

        $repository = $this->cache->store($this->idempotencyStore);
        $key = $this->idempotencyPrefix.hash('sha256', $deliveryId);

        if ($this->idempotencyEnabled && ! $repository->add($key, 'processing', $this->idempotencyTtl)) {
            return false;
        }

        try {
            $this->events->dispatch($event);

            if ($this->idempotencyEnabled) {
                $repository->put($key, 'processed', $this->idempotencyTtl);
            }
        } catch (Throwable $exception) {
            if ($this->idempotencyEnabled) {
                $repository->forget($key);
            }

            throw $exception;
        }

        return true;
    }
}
