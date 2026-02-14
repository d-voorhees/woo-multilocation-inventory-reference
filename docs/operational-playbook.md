# Operational Playbook

Internal runbook for responding to inventory sync issues. Written for the admin UI shipped with this reference plugin.

## Alert signals

| Signal | Where to look |
| --- | --- |
| Webhook 401 spikes | Reverse proxy logs, rotated webhook secret |
| Queue backlog | WooCommerce → Status → Scheduled Actions, filter group `mm-inventory` |
| Dead letters | WooCommerce → Inventory Dead Letters |
| Stock drift | WooCommerce → Inventory Sync |
| ERP unreachable | Mock ERP `/health`, container logs |

## Queue backed up

1. Open **WooCommerce → Status → Scheduled Actions**
2. Filter by group `mm-inventory`
3. Check for pending `mm_inventory/process_inbound` or `mm_inventory/process_outbound` actions
4. If actions are `failed`, read the log note for the error message
5. Common causes:
   - Product lock contention (same SKU burst): usually self-resolves on retry
   - Unknown SKU: fix catalog mapping, replay dead letter
   - ERP 503: wait for mock ERP latency/failure window to pass

To force processing in local dev:

```bash
wp action-scheduler run --due-now
```

## Replay a dead letter event

1. Go to **WooCommerce → Inventory Dead Letters**
2. Find the row by reference ID or error message
3. Click **Replay**
4. Inbound replays create a new pending event and enqueue processing
5. Outbound replays re-enqueue the original payload

Verify outcome:

- Inbound: check product meta `_mm_inv_stock_{location}`
- Outbound: `curl http://localhost:8080/stock/DEMO-SKU-001/LOC-001`

## Manually resolve a discrepancy

1. Run reconciliation: **Inventory Sync → Run Reconciliation Now**
2. Filter by location and SKU
3. Determine authoritative source (usually ERP for inbound-heavy retailers)
4. Fix ERP via `POST /stock/set` or send a signed inbound webhook with correct absolute qty
5. Re-run reconciliation to confirm the row clears on the next mismatch cycle

Example ERP fix:

```bash
curl -X POST http://localhost:8080/stock/set \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":10}'
```

Then align Woo:

```bash
php examples/signing-helper.php
# send the generated curl with the desired quantity
wp action-scheduler run --due-now
```

## Conflict investigation

1. Query `mm_inv_conflicts` or review logs with `WP_DEBUG` enabled
2. Compare `source_timestamp` on the rejected event vs `_mm_inv_stock_updated_{location}` meta
3. If ERP should win, ensure inbound payloads carry accurate timestamps
4. If bidirectional writes are required, switch to `delta_merge` (see conflict-resolution-strategies.md)

## Simulate register override (testing)

```bash
curl -X POST http://localhost:8080/admin/conflict \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":3}'
```

Then send an inbound webhook with an older timestamp to observe last-writer-wins rejection.

## Escalation checklist

- [ ] Identify affected SKUs and locations
- [ ] Check dead letters for repeated errors
- [ ] Export reconciliation Markdown for operations
- [ ] Confirm ERP health and failure rate settings
- [ ] Replay or manually correct after root cause is fixed
- [ ] Re-run reconciliation and archive the export
