<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Webhookery\Laravel\Events\WebhookReceived;
use Webhookery\Laravel\Facades\Webhookery;
use Webhookery\Laravel\Tests\TestCase;
use Webhookery\Laravel\WebhookeryManager;

final class WebhookEndpointTest extends TestCase
{
    private const BODY = '{"event":"order.paid","amount":99,"currency":"EUR"}';

    public function testMergesTheConfigurationAndResolvesTheFacade(): void
    {
        self::assertSame('whsec_test', config('webhookery.secret'));
        self::assertInstanceOf(WebhookeryManager::class, Webhookery::getFacadeRoot());
        self::assertTrue(Webhookery::isConfigured());
    }

    public function testDispatchesWebhookReceivedForAValidDelivery(): void
    {
        Event::fake();

        $response = $this->deliver(self::BODY, 'delivery-1');

        $response->assertNoContent();
        Event::assertDispatchedTimes(WebhookReceived::class, 1);
        Event::assertDispatched(WebhookReceived::class, function (WebhookReceived $event): bool {
            return $event->deliveryId === 'delivery-1'
                && $event->rawBody === self::BODY
                && $event->payload === ['event' => 'order.paid', 'amount' => 99, 'currency' => 'EUR']
                && $event->data('event') === 'order.paid'
                && $event->data('missing', 'fallback') === 'fallback'
                && $event->receivedAt === '2026-12-24T12:00:00+00:00'
                && array_key_exists('webhook-signature', $event->headers)
                && array_key_exists('webhook-id', $event->headers);
        });
    }

    public function testAcknowledgesARetryWithoutDispatchingItTwice(): void
    {
        Event::fake();

        $this->deliver(self::BODY, 'delivery-retry')->assertNoContent();
        $this->deliver(self::BODY, 'delivery-retry')->assertNoContent();

        Event::assertDispatchedTimes(WebhookReceived::class, 1);
    }

    public function testTheSamePayloadWithANewDeliveryIdIsProcessedAgain(): void
    {
        Event::fake();

        $this->deliver(self::BODY, 'delivery-one')->assertNoContent();
        $this->deliver(self::BODY, 'delivery-two')->assertNoContent();

        Event::assertDispatchedTimes(WebhookReceived::class, 2);
    }

    public function testRejectsAnInvalidSignature(): void
    {
        Event::fake();

        $response = $this->deliver(self::BODY, 'delivery-1', 't='.now()->getTimestamp().',v1='.base64_encode('wrong'));

        $response->assertStatus(400)->assertJson(['error' => 'invalid_signature']);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testRejectsAnExpiredSignature(): void
    {
        Event::fake();

        $response = $this->deliver(
            self::BODY,
            'delivery-old',
            $this->signature(self::BODY, now()->getTimestamp() - 301),
        );

        $response->assertStatus(400)->assertJson(['error' => 'invalid_signature']);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testRejectsAMissingDeliveryId(): void
    {
        Event::fake();

        $response = $this->call(
            'POST',
            '/webhooks/incoming',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_WEBHOOK_SIGNATURE' => $this->signature(self::BODY),
            ],
            self::BODY,
        );

        $response->assertStatus(400)->assertJson(['error' => 'missing_delivery_id']);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testReturns503WhenTheSecretIsNotConfigured(): void
    {
        config(['webhookery.secret' => '']);
        Event::fake();

        $response = $this->deliver(self::BODY, 'delivery-1');

        $response->assertStatus(503)->assertJson(['error' => 'not_configured']);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testReleasesTheDeliveryIdWhenAListenerFails(): void
    {
        $this->withoutExceptionHandling();
        Event::listen(WebhookReceived::class, static function (): void {
            throw new RuntimeException('handler is down');
        });

        try {
            $this->deliver(self::BODY, 'delivery-fail');
            self::fail('The listener exception should bubble to Laravel.');
        } catch (RuntimeException $exception) {
            self::assertSame('handler is down', $exception->getMessage());
        }

        $key = 'webhookery.delivery.'.hash('sha256', 'delivery-fail');
        self::assertNull(Cache::store()->get($key));
    }

    public function testIdempotencyCanBeDisabled(): void
    {
        config(['webhookery.idempotency.enabled' => false]);
        Event::fake();

        $this->deliver(self::BODY, 'delivery-1')->assertNoContent();
        $this->deliver(self::BODY, 'delivery-1')->assertNoContent();

        Event::assertDispatchedTimes(WebhookReceived::class, 2);
    }

    public function testMiddlewareVerifiesACustomRouteWithoutDispatching(): void
    {
        Event::fake();
        Route::post('/custom-webhook', static fn (): string => 'ok')->middleware('webhookery.verify');

        $invalid = $this->deliver(
            self::BODY,
            'delivery-1',
            't='.now()->getTimestamp().',v1='.base64_encode('wrong'),
            path: 'custom-webhook',
        );
        $invalid->assertStatus(400)->assertJson(['error' => 'invalid_signature']);

        $valid = $this->deliver(self::BODY, 'delivery-1', path: 'custom-webhook');
        $valid->assertOk();
        self::assertSame('ok', $valid->getContent());
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testACustomRouteCanUseTheManager(): void
    {
        Event::fake();
        Route::post('/custom-receive', static function (Request $request): string {
            Webhookery::receive($request);

            return 'done';
        });

        $this->deliver(self::BODY, 'delivery-custom', path: 'custom-receive')->assertOk();

        Event::assertDispatchedTimes(WebhookReceived::class, 1);
    }

    private function deliver(string $body, string $deliveryId, ?string $signature = null, string $path = 'webhooks/incoming'): TestResponse
    {
        return $this->call(
            'POST',
            '/'.$path,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_WEBHOOK_ID' => $deliveryId,
                'HTTP_WEBHOOK_SIGNATURE' => $signature ?? $this->signature($body),
            ],
            $body,
        );
    }
}
