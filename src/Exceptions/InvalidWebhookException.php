<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Exceptions;

use RuntimeException;

final class InvalidWebhookException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
