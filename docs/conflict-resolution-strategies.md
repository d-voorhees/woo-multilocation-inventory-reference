# Conflict Resolution Strategies

Two strategies are implemented and selectable via `mm_inventory_resolution_strategy`.

## Strategy comparison

| Strategy | Option value | Best for |
| --- | --- | --- |
| Last writer wins | `last_writer_wins` | ERP is authoritative, one-way sync |
| Delta merge | `delta_merge` | Bidirectional writes (online + in-store) |

## Scenario 1: In-store sale during pending online order

**Setup:** Online order is placed but not yet fulfilled. A register sale decrements the same SKU at the same location.

**Last writer wins:** The ERP sends an absolute update with a newer `source_timestamp` after the register sale. Woo accepts it and overwrites local stock. The pending order may now oversell if operations do not re-allocate fulfillment location.

**Delta merge:** The register sends `mode: delta, quantity: -1`. Woo applies the delta to current stock regardless of pending orders. Operations still need fulfillment rules, but stock counts stay mathematically consistent with both write paths.

**Production note:** Pair delta merge with a fulfillment allocation service that reserves stock at order creation, not at completion.

## Scenario 2: Simultaneous online and in-store sale of the last unit

**Setup:** One unit remains at `LOC-003`. An online checkout and an in-store sale complete within seconds.

**Last writer wins:** Whichever event carries the newer `source_timestamp` wins. The loser is rejected as stale and logged to `mm_inv_conflicts`. You will likely end up with one oversell that reconciliation catches.

**Delta merge:** Both events apply as deltas (`-1` each). Stock floors at zero. You still have a business oversell, but the count is predictable and reconciliation surfaces the negative delta against ERP.

**Mitigation in production:** pessimistic locking at the ERP layer, or reservation holds with TTL at order creation.

## Scenario 3: Manual register adjustment overriding an automated update

**Setup:** An automated ERP sync sets `DEMO-SKU-001` at `LOC-001` to 10. A manager manually counts 7 units and punches it into the register.

**Last writer wins:** If the manual adjustment arrives with a newer timestamp, Woo sets stock to 7. If an older automated batch job arrives afterward, it is rejected as stale.

**Delta merge:** Manual adjustment should be sent as `mode: absolute` from ERP. The resolver converts it to a delta against local stock. Subsequent automated deltas stack on top.

**Testing in this repo:**

```bash
# Simulate register override at mock ERP
curl -X POST http://localhost:8080/admin/conflict \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":7}'

# Then send inbound webhook with older timestamp (should conflict under LWW)
```

## Conflict audit trail

All conflicts under last-writer-wins are recorded in `mm_inv_conflicts` with:

- product and location
- strategy used
- incoming vs existing quantities
- resolved quantity
- source timestamp

Review these alongside dead letters when investigating stock drift.

## Switching strategies

```bash
wp option update mm_inventory_resolution_strategy delta_merge
```

Do not switch strategies during an active backlog without replaying dead letters and running reconciliation first.
