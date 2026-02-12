<?php

declare(strict_types=1);

namespace MMInventory\Reconciliation;

final class DiscrepancyStore
{
    /**
     * Record a reconciliation discrepancy.
     */
    public function record(
        int $productId,
        string $sku,
        string $locationId,
        int $wooQty,
        int $erpQty,
        \DateTimeImmutable $reconciledAt
    ): int {
        global $wpdb;

        $delta = $wooQty - $erpQty;

        $wpdb->insert(
            $wpdb->prefix . 'mm_inv_discrepancies',
            [
                'product_id' => $productId,
                'sku' => $sku,
                'location_id' => $locationId,
                'woo_qty' => $wooQty,
                'erp_qty' => $erpQty,
                'delta' => $delta,
                'reconciled_at' => $reconciledAt->format('Y-m-d H:i:s'),
            ],
            ['%d', '%s', '%s', '%d', '%d', '%d', '%s']
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function query(?string $locationId, ?string $sku, ?string $from, ?string $to, int $limit = 200): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'mm_inv_discrepancies';
        $where = ['1=1'];
        $params = [];

        if ($locationId !== null && $locationId !== '') {
            $where[] = 'location_id = %s';
            $params[] = $locationId;
        }

        if ($sku !== null && $sku !== '') {
            $where[] = 'sku = %s';
            $params[] = $sku;
        }

        if ($from !== null && $from !== '') {
            $where[] = 'reconciled_at >= %s';
            $params[] = $from . ' 00:00:00';
        }

        if ($to !== null && $to !== '') {
            $where[] = 'reconciled_at <= %s';
            $params[] = $to . ' 23:59:59';
        }

        $sql = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where)
            . ' ORDER BY reconciled_at DESC LIMIT %d';
        $params[] = $limit;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $prepared = $wpdb->prepare($sql, ...$params);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($prepared, ARRAY_A);

        return is_array($rows) ? $rows : [];
    }
}
