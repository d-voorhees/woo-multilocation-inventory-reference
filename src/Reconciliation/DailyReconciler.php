<?php

declare(strict_types=1);

namespace MMInventory\Reconciliation;

use MMInventory\Locations\LocationRegistry;
use MMInventory\Locations\StockRepository;
use MMInventory\Outbound\ErpClient;
use MMInventory\Support\Logger;

final class DailyReconciler
{
    public const HOOK = 'mm_inventory/reconcile_daily';

    private DiscrepancyStore $discrepancies;

    private StockRepository $stock;

    private ErpClient $erp;

    private Logger $logger;

    public function __construct()
    {
        $this->discrepancies = new DiscrepancyStore();
        $this->stock = new StockRepository();
        $this->erp = new ErpClient();
        $this->logger = new Logger();
    }

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'run']);

        add_action('init', static function (): void {
            if (! wp_next_scheduled(self::HOOK)) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
            }
        });
    }

    /**
     * Compare Woo per-location stock against mock ERP.
     */
    public function run(): void
    {
        $registry = new LocationRegistry();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $products = wc_get_products([
            'limit' => -1,
            'return' => 'ids',
            'status' => 'publish',
        ]);

        foreach ($products as $productId) {
            $product = wc_get_product($productId);
            if ($product === false) {
                continue;
            }

            $sku = $product->get_sku();
            if ($sku === '') {
                continue;
            }

            foreach ($registry->allActive() as $location) {
                $wooQty = $this->stock->get($productId, $location['code']);

                try {
                    $erp = $this->erp->getStock($sku, $location['code']);
                    $erpQty = (int) ($erp['quantity'] ?? 0);
                } catch (\Throwable $e) {
                    $this->logger->warning('Reconciliation ERP fetch failed', [
                        'sku' => $sku,
                        'location' => $location['code'],
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }

                if ($wooQty !== $erpQty) {
                    $this->discrepancies->record($productId, $sku, $location['code'], $wooQty, $erpQty, $now);
                }
            }
        }

        $this->logger->info('Daily reconciliation completed');
    }
}
