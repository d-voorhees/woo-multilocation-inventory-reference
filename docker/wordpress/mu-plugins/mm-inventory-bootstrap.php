<?php
/**
 * Bootstrap plugin options in local Docker environment.
 */

add_action('plugins_loaded', static function (): void {
    if (get_option('mm_inventory_webhook_secret')) {
        return;
    }

    $secret = getenv('MM_INVENTORY_WEBHOOK_SECRET') ?: 'dev-webhook-secret-change-me';
    $erpUrl = getenv('MM_INVENTORY_ERP_BASE_URL') ?: 'http://mock-erp:8080';

    update_option('mm_inventory_webhook_secret', $secret);
    update_option('mm_inventory_erp_base_url', $erpUrl);
    update_option('mm_inventory_resolution_strategy', 'last_writer_wins');
    update_option('mm_inventory_default_fulfillment_location', 'LOC-001');
}, 5);
