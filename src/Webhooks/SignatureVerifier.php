<?php

declare(strict_types=1);

namespace MMInventory\Webhooks;

use MMInventory\Exceptions\SignatureException;

final class SignatureVerifier
{
    /**
     * Verify HMAC-SHA256 signature from X-MM-Signature header.
     *
     * @throws SignatureException
     */
    public function verify(string $rawBody, string $signatureHeader, ?string $secret = null): void
    {
        $secret = $secret ?? $this->getSecret();

        if ($secret === '') {
            throw new SignatureException('Webhook secret is not configured.');
        }

        if ($signatureHeader === '') {
            throw new SignatureException('Missing signature header.');
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        if (! hash_equals($expected, $this->normalizeSignature($signatureHeader))) {
            throw new SignatureException('Invalid webhook signature.');
        }
    }

    /**
     * Generate a signature for testing.
     */
    public function sign(string $rawBody, ?string $secret = null): string
    {
        $secret = $secret ?? $this->getSecret();

        return hash_hmac('sha256', $rawBody, $secret);
    }

    private function getSecret(): string
    {
        return (string) get_option('mm_inventory_webhook_secret', '');
    }

    private function normalizeSignature(string $header): string
    {
        if (str_starts_with($header, 'sha256=')) {
            return substr($header, 7);
        }

        return $header;
    }
}
