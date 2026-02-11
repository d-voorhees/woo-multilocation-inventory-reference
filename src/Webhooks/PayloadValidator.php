<?php

declare(strict_types=1);

namespace MMInventory\Webhooks;

use MMInventory\Exceptions\ValidationException;

final class PayloadValidator
{
    /**
     * Validate inbound webhook payload structure.
     *
     * @param array<string, mixed> $payload
     * @return array{event_id: string, sku: string, location_id: string, quantity: int, source_timestamp: string, mode: string}
     * @throws ValidationException
     */
    public function validate(array $payload): array
    {
        $required = ['event_id', 'sku', 'location_id', 'quantity', 'source_timestamp'];
        foreach ($required as $field) {
            if (! isset($payload[$field]) || $payload[$field] === '') {
                throw new ValidationException(sprintf('Missing required field: %s', $field));
            }
        }

        if (! is_string($payload['event_id']) || strlen($payload['event_id']) > 64) {
            throw new ValidationException('event_id must be a string up to 64 characters.');
        }

        if (! is_string($payload['sku'])) {
            throw new ValidationException('sku must be a string.');
        }

        if (! is_string($payload['location_id'])) {
            throw new ValidationException('location_id must be a string.');
        }

        if (! is_numeric($payload['quantity'])) {
            throw new ValidationException('quantity must be numeric.');
        }

        if (! is_string($payload['source_timestamp'])) {
            throw new ValidationException('source_timestamp must be an ISO 8601 string.');
        }

        $timestamp = strtotime($payload['source_timestamp']);
        if ($timestamp === false) {
            throw new ValidationException('source_timestamp is not a valid datetime.');
        }

        $mode = isset($payload['mode']) && is_string($payload['mode']) ? $payload['mode'] : 'absolute';

        if (! in_array($mode, ['absolute', 'delta'], true)) {
            throw new ValidationException('mode must be absolute or delta.');
        }

        return [
            'event_id' => $payload['event_id'],
            'sku' => $payload['sku'],
            'location_id' => $payload['location_id'],
            'quantity' => (int) $payload['quantity'],
            'source_timestamp' => gmdate('Y-m-d H:i:s', $timestamp),
            'mode' => $mode,
        ];
    }
}
