<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool isConfigured()
 * @method static bool verify(\Illuminate\Http\Request $request, ?\DateTimeInterface $now = null)
 * @method static bool receive(\Illuminate\Http\Request $request, ?\DateTimeInterface $now = null)
 *
 * @see \Webhookery\Laravel\WebhookeryManager
 */
final class Webhookery extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Webhookery\Laravel\WebhookeryManager::class;
    }
}
