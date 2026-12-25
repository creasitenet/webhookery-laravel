<?php

declare(strict_types=1);

namespace Webhookery\Laravel\Tests\Unit;

use DateTimeImmutable;
use Webhookery\Laravel\Signatures\SignatureVerifier;
use Webhookery\Laravel\Tests\TestCase;

final class SignatureVerifierTest extends TestCase
{
    private const BODY = '{"event":"order.paid","amount":99}';

    public function testVerifiesAValidSignature(): void
    {
        $verifier = new SignatureVerifier('whsec_test', 300);

        self::assertTrue($verifier->verify($this->signature(self::BODY), self::BODY));
        self::assertTrue($verifier->isConfigured());
    }

    public function testAcceptsTheTimestampAtTheToleranceBoundary(): void
    {
        $verifier = new SignatureVerifier('whsec_test', 300);
        $now = new DateTimeImmutable('2026-12-24 12:00:00 UTC');
        $timestamp = $now->getTimestamp() - 300;

        self::assertTrue($verifier->verify($this->signature(self::BODY, $timestamp), self::BODY, $now));
    }

    public function testRejectsATimestampOutsideTheTolerance(): void
    {
        $verifier = new SignatureVerifier('whsec_test', 300);
        $now = new DateTimeImmutable('2026-12-24 12:00:00 UTC');
        $timestamp = $now->getTimestamp() - 301;

        self::assertFalse($verifier->verify($this->signature(self::BODY, $timestamp), self::BODY, $now));
    }

    public function testRejectsATamperedBody(): void
    {
        $verifier = new SignatureVerifier('whsec_test', 300);

        self::assertFalse($verifier->verify($this->signature(self::BODY), self::BODY.' ', new DateTimeImmutable('2026-12-24 12:00:00 UTC')));
    }

    public function testRejectsAWrongSecret(): void
    {
        $verifier = new SignatureVerifier('whsec_other', 300);

        self::assertFalse($verifier->verify($this->signature(self::BODY), self::BODY));
    }

    public function testAcceptsOneValidSignatureAmongSeveralV1Values(): void
    {
        $timestamp = (new DateTimeImmutable('2026-12-24 12:00:00 UTC'))->getTimestamp();
        $valid = 'v1='.base64_encode(hash_hmac('sha256', $timestamp.'.'.self::BODY, 'whsec_test', true));
        $header = 't='.$timestamp.',v1='.base64_encode('wrong').','.$valid;
        $verifier = new SignatureVerifier('whsec_test', 300);

        self::assertTrue($verifier->verify($header, self::BODY, new DateTimeImmutable('2026-12-24 12:00:00 UTC')));
    }

    public function testRejectsMalformedOrEmptyHeaders(): void
    {
        $verifier = new SignatureVerifier('whsec_test', 300);

        self::assertFalse($verifier->verify('', self::BODY));
        self::assertFalse($verifier->verify('t=abc,v1=abc', self::BODY));
        self::assertFalse($verifier->verify('t=123', self::BODY));
        self::assertFalse($verifier->verify('t='.(new DateTimeImmutable('2026-12-24 12:00:00 UTC'))->getTimestamp().',v1=not-base64!', self::BODY, new DateTimeImmutable('2026-12-24 12:00:00 UTC')));
    }

    public function testIsNotConfiguredWithoutASecret(): void
    {
        $verifier = new SignatureVerifier('', 300);

        self::assertFalse($verifier->isConfigured());
        self::assertFalse($verifier->verify($this->signature(self::BODY), self::BODY));
    }
}
