<?php

declare(strict_types=1);

namespace MMInventory\Tests\Unit;

use MMInventory\Webhooks\SignatureVerifier;
use MMInventory\Exceptions\SignatureException;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['mm_test_options'] = [
            'mm_inventory_webhook_secret' => 'test-secret',
        ];
    }

    public function testValidSignaturePasses(): void
    {
        $verifier = new SignatureVerifier();
        $body = '{"event_id":"abc"}';
        $signature = $verifier->sign($body, 'test-secret');

        $verifier->verify($body, 'sha256=' . $signature, 'test-secret');
        $this->assertTrue(true);
    }

    public function testInvalidSignatureThrows(): void
    {
        $verifier = new SignatureVerifier();
        $body = '{"event_id":"abc"}';

        $this->expectException(SignatureException::class);
        $verifier->verify($body, 'sha256=invalid', 'test-secret');
    }

    public function testMissingSignatureThrows(): void
    {
        $verifier = new SignatureVerifier();

        $this->expectException(SignatureException::class);
        $verifier->verify('{}', '', 'test-secret');
    }
}
