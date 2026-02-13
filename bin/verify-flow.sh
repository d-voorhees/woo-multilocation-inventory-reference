#!/usr/bin/env bash
# End-to-end verification script (requires running Docker stack).
set -euo pipefail

BASE="${1:-http://localhost:8081}"
ERP="${2:-http://localhost:8080}"

echo "== Health checks =="
curl -sf "${ERP}/health" | grep -q ok && echo "Mock ERP: OK"
curl -sf "${BASE}/wp-json/" >/dev/null && echo "WordPress: OK"

echo ""
echo "== Signed inbound webhook =="
OUTPUT=$(MM_INVENTORY_WEBHOOK_SECRET=dev-webhook-secret-change-me php examples/signing-helper.php "$BASE")
echo "$OUTPUT" | grep "^curl" | bash

echo ""
echo "== Process queue =="
docker compose run --rm --entrypoint wp wpcli action-scheduler run --due-now 2>/dev/null || echo "(run manually if wpcli unavailable)"

echo ""
echo "== Simulate ERP conflict =="
curl -s -X POST "${ERP}/admin/conflict" \
  -H 'Content-Type: application/json' \
  -d '{"sku":"DEMO-SKU-001","location_id":"LOC-001","quantity":3}'

echo ""
echo "== Done. Check WooCommerce -> Inventory Sync in admin. =="
