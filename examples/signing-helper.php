<?php

declare(strict_types=1);

/**
 * Generate a signed webhook payload for local testing.
 *
 * Usage: php examples/signing-helper.php [base-url]
 */

$baseUrl = $argv[1] ?? 'http://localhost:8081';
$secret = getenv('MM_INVENTORY_WEBHOOK_SECRET') ?: 'dev-webhook-secret-change-me';

$payload = [
    'event_id' => 'evt-' . bin2hex(random_bytes(8)),
    'sku' => 'DEMO-SKU-001',
    'location_id' => 'LOC-001',
    'quantity' => 12,
    'source_timestamp' => gmdate('c'),
    'mode' => 'absolute',
];

$body = json_encode($payload, JSON_THROW_ON_ERROR);
$signature = hash_hmac('sha256', $body, $secret);

$url = rtrim($baseUrl, '/') . '/wp-json/mm-inventory/v1/webhook/stock-update';

echo "Payload:\n{$body}\n\n";
echo "X-MM-Signature: sha256={$signature}\n\n";
echo "curl command:\n";
echo sprintf(
    "curl -i -X POST '%s' -H 'Content-Type: application/json' -H 'X-MM-Signature: sha256=%s' -d '%s'\n",
    $url,
    $signature,
    $body
);
