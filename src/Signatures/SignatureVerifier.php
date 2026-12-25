<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Signatures;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Verifies the gateway signature:
 *
 *     Webhook-Signature: t=<unix>,v1=<base64 HMAC-SHA256>
 *
 * The signed content is `<timestamp>.<raw body>` and the key is the UTF-8
 * bytes of the signing secret. The comparison is constant-time.
 */
final class SignatureVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {}

    public function isConfigured(): bool
    {
        return $this->secret !== '';
    }

    public function verify(string $signatureHeader, string $body, ?DateTimeInterface $now = null): bool
    {
        if (! $this->isConfigured() || trim($signatureHeader) === '') {
            return false;
        }

        $timestamp = null;
        /** @var list<string> $signatures */
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }

            if ($pair[0] === 't' && ctype_digit($pair[1])) {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1' && trim($pair[1]) !== '') {
                $signatures[] = trim($pair[1]);
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $nowTimestamp = ($now ?? Carbon::now())->getTimestamp();
        if ($this->toleranceSeconds < 0 || abs($nowTimestamp - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $this->secret, true);

        foreach ($signatures as $signature) {
            $decoded = base64_decode($signature, true);
            if ($decoded !== false && hash_equals($expected, $decoded)) {
                return true;
            }
        }

        return false;
    }
}
