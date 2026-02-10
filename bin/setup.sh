#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [ ! -f .env ]; then
  cp .env.example .env
fi

echo "Starting Docker environment..."
docker compose up -d --build

echo "Waiting for WordPress..."
sleep 15

echo "Installing Composer dependencies in plugin..."
docker compose run --rm --entrypoint sh wpcli -c "cd /var/www/html/wp-content/plugins/woo-multilocation-inventory-reference && composer install --no-interaction" 2>/dev/null || \
  (cd "$ROOT" && composer install --no-interaction)

echo "Bootstrapping WordPress (first run only)..."
docker compose run --rm --entrypoint sh wpcli -c '
  if ! wp core is-installed 2>/dev/null; then
    wp core install \
      --url=http://localhost:8081 \
      --title="MM Inventory Reference" \
      --admin_user=admin \
      --admin_password=admin \
      --admin_email=admin@example.com \
      --skip-email
  fi
  wp plugin install woocommerce --activate --force
  wp plugin activate woo-multilocation-inventory-reference
  wp option update mm_inventory_webhook_secret "${MM_INVENTORY_WEBHOOK_SECRET:-dev-webhook-secret-change-me}"
  wp option update mm_inventory_erp_base_url "http://mock-erp:8080"
  wp option update mm_inventory_resolution_strategy "last_writer_wins"
  wp option update mm_inventory_default_fulfillment_location "LOC-001"
  if ! wp post list --post_type=product --format=ids | grep -q "[0-9]"; then
    PRODUCT_ID=$(wp wc product create --user=admin --name="Demo Product" --type=simple --regular_price=29.99 --sku=DEMO-SKU-001 --porcelain)
    wp post meta update "$PRODUCT_ID" _mm_inv_stock_LOC-001 10
    wp post meta update "$PRODUCT_ID" _mm_inv_stock_LOC-002 5
    wp post meta update "$PRODUCT_ID" _mm_inv_stock_updated_LOC-001 "$(date -u +%Y-%m-%d\ %H:%M:%S)"
    wp post meta update "$PRODUCT_ID" _mm_inv_stock_updated_LOC-002 "$(date -u +%Y-%m-%d\ %H:%M:%S)"
    curl -s -X POST http://mock-erp:8080/stock/set \
      -H "Content-Type: application/json" \
      -d "{\"sku\":\"DEMO-SKU-001\",\"location_id\":\"LOC-001\",\"quantity\":10}" || true
    curl -s -X POST http://mock-erp:8080/stock/set \
      -H "Content-Type: application/json" \
      -d "{\"sku\":\"DEMO-SKU-001\",\"location_id\":\"LOC-002\",\"quantity\":5}" || true
  fi
'

echo ""
echo "Environment ready."
echo "  WordPress:  http://localhost:8081/wp-admin  (admin / admin)"
echo "  Mock ERP:   http://localhost:8080/health"
echo "  Webhook:    POST http://localhost:8081/wp-json/mm-inventory/v1/webhook/stock-update"
echo ""
echo "Run: php examples/signing-helper.php to generate a signed test webhook."
