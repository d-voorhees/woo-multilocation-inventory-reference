<?php

declare(strict_types=1);

namespace MMInventory\Support;

final class Migrations
{
    private const OPTION_KEY = 'mm_inventory_db_version';

    private const VERSION = 1;

    public function maybeMigrate(): void
    {
        $current = (int) get_option(self::OPTION_KEY, 0);
        if ($current >= self::VERSION) {
            return;
        }

        $this->migrate();
    }

    public function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        $inbound = $wpdb->prefix . 'mm_inv_inbound_events';
        $sql = "CREATE TABLE {$inbound} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id varchar(64) NOT NULL,
            payload longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            processed_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_id (event_id),
            KEY status (status)
        ) {$charset};";
        dbDelta($sql);

        $conflicts = $wpdb->prefix . 'mm_inv_conflicts';
        $sql = "CREATE TABLE {$conflicts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint(20) unsigned NOT NULL,
            location_id varchar(32) NOT NULL,
            strategy varchar(32) NOT NULL,
            incoming_qty int NOT NULL,
            existing_qty int NOT NULL,
            resolved_qty int NOT NULL,
            source_timestamp datetime NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY product_location (product_id, location_id)
        ) {$charset};";
        dbDelta($sql);

        $deadLetter = $wpdb->prefix . 'mm_inv_dead_letters';
        $sql = "CREATE TABLE {$deadLetter} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            direction varchar(16) NOT NULL,
            reference_id varchar(64) NOT NULL,
            payload longtext NOT NULL,
            error_message text NOT NULL,
            retry_count int NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY direction (direction)
        ) {$charset};";
        dbDelta($sql);

        $discrepancies = $wpdb->prefix . 'mm_inv_discrepancies';
        $sql = "CREATE TABLE {$discrepancies} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint(20) unsigned NOT NULL,
            sku varchar(64) NOT NULL,
            location_id varchar(32) NOT NULL,
            woo_qty int NOT NULL,
            erp_qty int NOT NULL,
            delta int NOT NULL,
            reconciled_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY location_product (location_id, product_id),
            KEY reconciled_at (reconciled_at)
        ) {$charset};";
        dbDelta($sql);

        update_option(self::OPTION_KEY, self::VERSION);
    }
}
