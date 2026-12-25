<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\TestCase as Orchestra;
use Webhookery\Laravel\WebhookeryServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WebhookeryServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('webhookery.enabled', true);
        $app['config']->set('webhookery.secret', 'whsec_test');
        $app['config']->set('webhookery.tolerance', 300);
        $app['config']->set('webhookery.path', 'webhooks/incoming');
        $app['config']->set('webhookery.signature_header', 'Webhook-Signature');
        $app['config']->set('webhookery.delivery_header', 'Webhook-Id');
        $app['config']->set('webhookery.route.enabled', true);
        $app['config']->set('webhookery.route.middleware', []);
        $app['config']->set('webhookery.idempotency.enabled', true);
        $app['config']->set('webhookery.idempotency.store', null);
        $app['config']->set('webhookery.idempotency.ttl', 86400);
        $app['config']->set('webhookery.idempotency.prefix', 'webhookery.delivery.');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-24 12:00:00');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function signature(string $body, ?int $timestamp = null, string $secret = 'whsec_test'): string
    {
        $timestamp ??= Carbon::now()->getTimestamp();
        $mac = hash_hmac('sha256', $timestamp.'.'.$body, $secret, true);

        return 't='.$timestamp.',v1='.base64_encode($mac);
    }
}
