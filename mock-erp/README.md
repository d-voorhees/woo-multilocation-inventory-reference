# Mock ERP Service

Standalone PHP service that simulates an external inventory system for the reference plugin.

## Endpoints

| Method | Path | Description |
| --- | --- | --- |
| GET | `/stock/{sku}/{location}` | Read stock level |
| POST | `/stock/decrement` | Decrement stock (order fulfillment) |
| POST | `/stock/set` | Set absolute stock |
| POST | `/admin/conflict` | Simulate manual register adjustment |
| GET | `/health` | Health check |

## Behavior

- Random latency between 100ms and 3000ms on every request
- 5% random failure rate (HTTP 503) by default
- Stock persisted to `MM_ERP_STORAGE` (default `/data/stock.json` in Docker)

## Local run

```bash
php -S localhost:8080 server.php
```

## Simulate a conflicting write

```bash
curl -X POST http://localhost:8080/admin/conflict \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":3}'
```
