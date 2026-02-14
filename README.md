# WooCommerce Multi-Location Inventory Sync (Reference)

Multi-location retail on WooCommerce breaks down the moment stock lives in more than one physical place and more than one system writes to it. Native Woo tracks a single quantity per SKU. Marketplace plugins bolt on location pickers without solving sync, ordering, conflict resolution, or reconciliation against the system that actually holds the truth (your ERP, POS, or WMS). Naive approaches (synchronous webhooks that update post meta inline, cron jobs that overwrite totals, or "just use meta fields") fail under concurrent sales, partial fulfillment, and register adjustments. This repo shows the architecture that survives those constraints.

## Scope and intent

This is a **reference architecture**, not a turnkey plugin. It is sanitized public code: no client integrations, no proprietary endpoints, no real ERP credentials. External inventory is represented by a mock adapter you can run locally. The value is in the patterns (webhook intake, queue workers, per-product locking, conflict strategies, dead letters, daily reconciliation) and the documentation that explains why each piece exists.

## What this repo demonstrates

- Seven-location inventory model with per-location stock meta on product variations
- HMAC-authenticated inbound webhook that never processes inline (validate, persist, queue, 202)
- Idempotent event intake via `event_id` with replay protection
- Action Scheduler workers with per-product locking and exponential backoff
- Dead letter queue surfaced in admin with manual replay
- Two conflict resolution strategies: last-writer-wins and delta merge
- Outbound order-completion sync to ERP with correlation IDs and retry handling
- Partial-fulfillment support via per-line-item location meta
- Daily reconciliation job with filterable admin report and Markdown export
- Mock ERP with intentional latency and random failures for resilience testing
- Docker Compose environment that boots WordPress, MySQL, and the mock ERP together

## Architecture overview

```mermaid
flowchart LR
    subgraph inbound [Inbound Path]
        ERP1[External System] -->|POST webhook| API[REST Endpoint]
        API -->|persist| EVT[(Inbound Events)]
        API -->|enqueue| Q[Action Scheduler]
        Q --> PROC[InboundProcessor]
        PROC --> STOCK[(Per-Location Meta)]
    end

    subgraph outbound [Outbound Path]
        ORDER[Woo Order Completed] --> OUT[OutboundProcessor]
        OUT --> ERP2[Mock ERP]
        OUT --> STOCK
    end

    subgraph reconcile [Reconciliation]
        CRON[Daily Job] --> COMP[Compare Woo vs ERP]
        COMP --> DISC[(Discrepancies)]
        ADMIN[Admin UI] --> DISC
    end
```

Deeper diagrams and sequence charts: [docs/architecture-overview.md](docs/architecture-overview.md)

## Quick start

```bash
git clone <repo-url> woo-multilocation-inventory-reference
cd woo-multilocation-inventory-reference
cp .env.example .env
chmod +x bin/setup.sh
./bin/setup.sh
```

Or manually:

```bash
docker compose up -d --build
composer install
docker compose run --rm --entrypoint sh wpcli -c '...'  # see bin/setup.sh
```

**Admin login:** http://localhost:8081/wp-admin  
User: `admin` / Password: `admin`

### Walkthrough: inbound webhook to reconciliation

1. **Send a signed stock update**

```bash
php examples/signing-helper.php http://localhost:8081
# copy and run the printed curl command
```

2. **Process the queue**

```bash
docker compose run --rm --entrypoint wp wpcli action-scheduler run --due-now
```

3. **Verify stock** in the product editor or via WP-CLI:

```bash
docker compose run --rm --entrypoint wp wpcli post meta get <product_id> _mm_inv_stock_LOC-001
```

4. **Trigger a conflict** (last-writer-wins mode):

```bash
# Simulate register override at ERP
curl -X POST http://localhost:8080/admin/conflict \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":3}'

# Send webhook with older source_timestamp (see examples/sample-webhook-payloads/)
```

5. **Run reconciliation:** WooCommerce → Inventory Sync → Run Reconciliation Now

6. **Export report:** same page → Export Markdown

## Components

| Component | Doc |
| --- | --- |
| Webhook intake and HMAC auth | [docs/webhook-protocol.md](docs/webhook-protocol.md) |
| Conflict resolution | [docs/conflict-resolution-strategies.md](docs/conflict-resolution-strategies.md) |
| Reconciliation | [docs/reconciliation.md](docs/reconciliation.md) |
| Operations runbook | [docs/operational-playbook.md](docs/operational-playbook.md) |
| Production deployment notes | [docs/deployment-considerations.md](docs/deployment-considerations.md) |
| Mock ERP API | [mock-erp/README.md](mock-erp/README.md) |

## Design decisions and tradeoffs

**Action Scheduler over custom tables or Redis queues.** WooCommerce already ships Action Scheduler. It gives retries, admin visibility, and grouping without operating a second queue infrastructure. Tradeoff: on very high volume catalogs you need a dedicated runner and possibly the high-volume plugin. For seven retail locations and SKU counts in the low tens of thousands, it is the right default.

**Last-writer-wins as default, delta merge as the bidirectional option.** When the ERP is authoritative and Woo is read-mostly for stock display, absolute sets with timestamp ordering are simple and auditable. When registers and online both write, absolute overwrites lose data. Delta merge applies increments from each source. We ship both because the correct choice depends on write direction, not on what is easier to code.

**Idempotency at the webhook layer via `event_id`.** Network retries are guaranteed. Storing the event before enqueueing means a duplicate POST never schedules two jobs. Tradeoff: the table grows and needs retention policy in production. The alternative (idempotent workers only) still wastes compute and can race before the lock is acquired.

**Per-product locking via transients.** Cheap, works in single-node WordPress, prevents two workers from writing the same SKU concurrently. Tradeoff: requires shared object cache for multi-node WordPress. Production deployments should use Redis-backed transients.

**Async webhook response (202).** ERP timeouts and ERP slowness should not block the caller. The mock ERP injects up to 3s latency and 5% failures to prove the point. Inline processing would pass that pain to the webhook sender.

**Reconciliation as compare-only.** This repo records discrepancies; it does not auto-heal. Auto-healing without human review causes silent data loss when the bug is in your own sync logic. Operations gets a Markdown export and decides.

## What this repo is not

- Not a packaged plugin for WooCommerce.com distribution
- Not connected to any specific ERP, POS, or WMS vendor
- Not a substitute for discovery on your actual integration constraints (SKU mapping, bundle handling, returns, transfers between locations)
- Not production-hardened auth, monitoring, or secret management out of the box

## Why this exists

Almost no contract WooCommerce developer can point to public, credible multi-location inventory work. This repository is the proof point behind that capability: patterns extracted from real integrations across seven physical retail locations, rebuilt as a reviewable reference by [Medium & Message](https://mediumandmessage.com).

## Development

```bash
composer install
composer test
```

PHPUnit covers resolvers, signature verification, job locking, and reconciliation reporting. CI runs on push via GitHub Actions.

## Repository name

Current name: `woo-multilocation-inventory-reference`. Shorter alternatives if you fork: `woo-ml-inventory-ref`, `wc-multiloc-inventory`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
