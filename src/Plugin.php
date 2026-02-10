<?php

declare(strict_types=1);

namespace MMInventory;

use MMInventory\Admin\DeadLetterPage;
use MMInventory\Admin\ReconciliationPage;
use MMInventory\Locations\LocationRegistry;
use MMInventory\Outbound\OrderCompletionHandler;
use MMInventory\Queue\InboundProcessor;
use MMInventory\Queue\OutboundProcessor;
use MMInventory\Reconciliation\DailyReconciler;
use MMInventory\Support\Migrations;
use MMInventory\Webhooks\InboundController;

final class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        (new Migrations())->maybeMigrate();

        $registry = new LocationRegistry();
        $registry->register();

        (new InboundController())->register();
        (new InboundProcessor())->register();
        (new OutboundProcessor())->register();
        (new OrderCompletionHandler())->register();
        (new DailyReconciler())->register();

        if (is_admin()) {
            (new ReconciliationPage())->register();
            (new DeadLetterPage())->register();
        }
    }

    public function activate(): void
    {
        (new Migrations())->migrate();
        (new LocationRegistry())->seedLocations();
        flush_rewrite_rules();
    }

    public function deactivate(): void
    {
        wp_clear_scheduled_hook('mm_inventory/reconcile_daily');
        flush_rewrite_rules();
    }
}
