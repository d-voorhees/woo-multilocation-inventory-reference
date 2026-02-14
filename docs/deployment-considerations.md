# Deployment Considerations

This reference plugin is not production-ready as shipped. Use these notes when adapting the pattern to a real deployment.

## Infrastructure

| Component | Recommendation |
| --- | --- |
| Queue | Action Scheduler with a dedicated runner (WP-CLI cron or Action Scheduler High Volume plugin) |
| Database | MySQL 8.0+, indexes on `mm_inv_*` filter columns |
| Webhook endpoint | Behind TLS termination, rate limited at the edge |
| ERP connectivity | Private network or mutual TLS, not public internet without auth |

## Secrets

- Store `mm_inventory_webhook_secret` in environment config, not in the database export
- Rotate secrets with dual-validation window (accept old + new signature for 24h)

## Scaling

- Per-product locking prevents race conditions but serializes bursts on hot SKUs
- For catalogs with flash-sale SKUs, shard queue workers by product ID hash
- Reconciliation is O(products x locations). Schedule off-peak and paginate in production

## High availability

- WordPress horizontal scaling requires shared object cache for transients (product locks)
- Action Scheduler requires a single leader cron or coordinated WP-CLI runners
- Dead letter table is your source of truth for manual recovery. Back it up.

## Monitoring

Export metrics from:

- Webhook response codes (202/400/401 rate)
- Action Scheduler pending count for group `mm-inventory`
- Dead letter insert rate
- Reconciliation discrepancy count per run

## Partial fulfillment in production

Orders spanning multiple locations need fulfillment allocation at pick/pack time. This repo defaults to `mm_inventory_default_fulfillment_location` when line meta is absent. Production systems should set `_mm_inv_fulfillment_location` from the OMS or POS at allocation time.

## Mock ERP to real ERP

Replace `ErpClient` HTTP calls with your vendor adapter. Keep the same outbound payload shape and retry semantics. The mock ERP's 5% failure rate exists to prove retry and dead letter handling. Real ERPs fail in worse ways.

## WordPress and WooCommerce versions

Minimum supported: WordPress 6.0, WooCommerce 8.0, PHP 8.1. Test upgrades in staging with a full Action Scheduler backlog replay.

## What not to deploy verbatim

- Seeded Portland location names
- Default admin credentials from `bin/setup.sh`
- `dev-webhook-secret-change-me`
- Daily cron without a real system cron or Action Scheduler runner
