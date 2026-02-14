# Reconciliation

Daily reconciliation compares WooCommerce per-location stock against the mock ERP and records mismatches.

## Schedule

The `mm_inventory/reconcile_daily` hook runs on WordPress daily cron. In Docker local dev, trigger manually from **WooCommerce → Inventory Sync → Run Reconciliation Now**.

## Algorithm

For each published product with a SKU:

1. Read Woo qty from `_mm_inv_stock_{location_code}` meta
2. Fetch ERP qty via `GET /stock/{sku}/{location}`
3. If values differ, insert a row into `mm_inv_discrepancies`

## Discrepancy schema

| Column | Description |
| --- | --- |
| `product_id` | WooCommerce product ID |
| `sku` | Product SKU |
| `location_id` | Location code |
| `woo_qty` | Quantity in Woo |
| `erp_qty` | Quantity reported by ERP |
| `delta` | `woo_qty - erp_qty` |
| `reconciled_at` | UTC timestamp of the check |

## Admin UI

**WooCommerce → Inventory Sync**

Filters:

- Location
- SKU
- Date range (on `reconciled_at`)

Actions:

- **Run Reconciliation Now**: executes the same logic as the daily job
- **Export Markdown**: downloads a table suitable for email to operations

## Interpreting deltas

| Delta sign | Typical cause |
| --- | --- |
| Positive | Woo has more than ERP (missed outbound decrement or duplicate inbound) |
| Negative | ERP has more than Woo (failed inbound, or manual ERP adjustment) |
| Zero | Should not appear in the report |

## Partial fulfillment

Orders that ship from multiple locations carry `_mm_inv_fulfillment_location` on each line item. Outbound decrements are per line item and per location. Reconciliation is also per location, so a partial fulfillment mismatch shows up only on the affected location rows.

## ERP failures during reconciliation

If the mock ERP returns 503 (simulated failure), that SKU/location pair is skipped for the run. Check dead letters and ERP health, then re-run.

## Markdown export example

```markdown
# Inventory Reconciliation Report

| SKU | Location | Woo Qty | ERP Qty | Delta | Reconciled At |
| --- | --- | --- | --- | --- | --- |
| DEMO-SKU-001 | LOC-001 | 10 | 8 | 2 | 2026-06-18 00:00:00 |
```

See [operational-playbook.md](operational-playbook.md) for remediation steps.
