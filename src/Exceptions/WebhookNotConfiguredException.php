<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Exceptions;

use RuntimeException;

final class WebhookNotConfiguredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The webhook signing secret is not configured.');
    }
}
