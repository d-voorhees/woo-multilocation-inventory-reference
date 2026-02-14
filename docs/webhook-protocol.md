# Webhook Protocol

Inbound stock updates arrive at:

```
POST /wp-json/mm-inventory/v1/webhook/stock-update
```

## Authentication

Requests must include an HMAC-SHA256 signature in the `X-MM-Signature` header.

```
X-MM-Signature: sha256=<hex digest>
```

The digest is computed over the raw request body:

```php
hash_hmac('sha256', $rawBody, $webhookSecret);
```

Invalid or missing signatures return `401`.

## Payload schema

```json
{
  "event_id": "evt-unique-id",
  "sku": "DEMO-SKU-001",
  "location_id": "LOC-001",
  "quantity": 12,
  "source_timestamp": "2026-06-18T12:00:00Z",
  "mode": "absolute"
}
```

| Field | Type | Required | Description |
| --- | --- | --- | --- |
| `event_id` | string (max 64) | yes | Unique id for idempotency |
| `sku` | string | yes | Product SKU |
| `location_id` | string | yes | Location code (e.g. `LOC-001`) |
| `quantity` | integer | yes | Absolute qty or delta depending on mode |
| `source_timestamp` | ISO 8601 string | yes | Authoritative write time from source |
| `mode` | string | no | `absolute` (default) or `delta` |

## Response codes

| Code | Meaning |
| --- | --- |
| `202` | Accepted. Event persisted and queued. Duplicate `event_id` also returns 202. |
| `400` | Malformed payload or validation failure. |
| `401` | Invalid or missing HMAC signature. |
| `409` | Reserved for synchronous conflict rejection (async conflicts are logged during processing). |
| `500` | Persistence failure. |

## Processing guarantee

The endpoint never applies stock inline. It validates, persists to `mm_inv_inbound_events`, enqueues an Action Scheduler job, and returns immediately.

## Idempotency

`event_id` is unique in `mm_inv_inbound_events`. Replays with the same `event_id` return `202` with `status: duplicate` and do not enqueue a second job.

## Testing locally

Use the signing helper:

```bash
php examples/signing-helper.php http://localhost:8081
```

Sample payloads live in `examples/sample-webhook-payloads/`.

## Partial fulfillment note

Outbound order events carry `_mm_inv_fulfillment_location` line item meta when an order spans multiple physical locations. Inbound webhooks are always per SKU and per location.
