<?php

declare(strict_types=1);

namespace MMInventory\Outbound;

use MMInventory\Queue\OutboundProcessor;

final class OrderCompletionHandler
{
    public function register(): void
    {
        add_action('woocommerce_order_status_completed', [$this, 'handle'], 10, 1);
    }

    /**
     * Queue outbound stock decrements when an order completes.
     */
    public function handle(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if ($order === false) {
            return;
        }

        $correlationId = 'order-' . $orderId;

        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product === false) {
                continue;
            }

            $sku = $product->get_sku();
            if ($sku === '') {
                continue;
            }

            $locationCode = (string) $item->get_meta('_mm_inv_fulfillment_location');
            if ($locationCode === '') {
                $locationCode = (string) get_option('mm_inventory_default_fulfillment_location', 'LOC-001');
            }

            $payload = [
                'correlation_id' => $correlationId,
                'order_id' => $orderId,
                'sku' => $sku,
                'location_id' => $locationCode,
                'quantity' => (int) $item->get_quantity(),
                'source_timestamp' => gmdate('c'),
            ];

            if (function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action(
                    OutboundProcessor::HOOK,
                    ['payload' => $payload],
                    'mm-inventory'
                );
            } else {
                do_action(OutboundProcessor::HOOK, ['payload' => $payload]);
            }
        }
    }
}
