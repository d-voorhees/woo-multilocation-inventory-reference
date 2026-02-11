<?php

declare(strict_types=1);

namespace MMInventory\Outbound;

use MMInventory\Exceptions\TimeoutException;
use MMInventory\Support\Logger;

final class ErpClient
{
    private Logger $logger;

    public function __construct(?Logger $logger = null)
    {
        $this->logger = $logger ?? new Logger();
    }

    /**
     * Fetch stock from mock ERP.
     *
     * @return array{sku: string, location_id: string, quantity: int}
     * @throws TimeoutException
     */
    public function getStock(string $sku, string $locationId): array
    {
        return $this->request('GET', sprintf('/stock/%s/%s', rawurlencode($sku), rawurlencode($locationId)));
    }

    /**
     * Decrement stock at ERP for order fulfillment.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws TimeoutException
     */
    public function decrement(array $payload): array
    {
        return $this->request('POST', '/stock/decrement', $payload);
    }

    /**
     * Set absolute stock at ERP.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws TimeoutException
     */
    public function setStock(array $payload): array
    {
        return $this->request('POST', '/stock/set', $payload);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     * @throws TimeoutException
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $baseUrl = rtrim((string) get_option('mm_inventory_erp_base_url', 'http://mock-erp:8080'), '/');
        $url = $baseUrl . $path;

        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ];

        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            throw new TimeoutException($response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw = wp_remote_retrieve_body($response);
        $decoded = json_decode($raw, true);

        if ($code >= 500 || $code === 0) {
            throw new TimeoutException(sprintf('ERP request failed with HTTP %d', $code));
        }

        if (! is_array($decoded)) {
            throw new TimeoutException('Invalid ERP response body.');
        }

        if ($code >= 400) {
            $message = isset($decoded['error']) ? (string) $decoded['error'] : 'ERP request failed.';
            throw new TimeoutException($message);
        }

        $this->logger->info('ERP request completed', ['method' => $method, 'path' => $path, 'code' => $code]);

        return $decoded;
    }
}
