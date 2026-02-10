<?php

declare(strict_types=1);

namespace MMInventory\Locations;

/**
 * Per-location stock schema:
 * meta key: _mm_inv_stock_{location_code}
 * value: integer quantity at that location
 */
final class StockRepository
{
    private const META_PREFIX = '_mm_inv_stock_';

    private const LAST_UPDATED_PREFIX = '_mm_inv_stock_updated_';

    /**
     * Get stock quantity for a product at a location.
     */
    public function get(int $productId, string $locationCode): int
    {
        $value = get_post_meta($productId, self::META_PREFIX . $locationCode, true);

        return $value !== '' ? (int) $value : 0;
    }

    /**
     * Set absolute stock at a location and record source timestamp.
     */
    public function set(int $productId, string $locationCode, int $quantity, \DateTimeImmutable $sourceTimestamp): void
    {
        update_post_meta($productId, self::META_PREFIX . $locationCode, max(0, $quantity));
        update_post_meta(
            $productId,
            self::LAST_UPDATED_PREFIX . $locationCode,
            $sourceTimestamp->format('Y-m-d H:i:s')
        );
    }

    /**
     * Apply a delta to stock at a location.
     */
    public function applyDelta(int $productId, string $locationCode, int $delta, \DateTimeImmutable $sourceTimestamp): int
    {
        $current = $this->get($productId, $locationCode);
        $newQty = max(0, $current + $delta);
        $this->set($productId, $locationCode, $newQty, $sourceTimestamp);

        return $newQty;
    }

    /**
     * Get the last update timestamp for a location, if any.
     */
    public function getLastUpdated(int $productId, string $locationCode): ?\DateTimeImmutable
    {
        $value = get_post_meta($productId, self::LAST_UPDATED_PREFIX . $locationCode, true);
        if ($value === '') {
            return null;
        }

        $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $value);

        return $dt !== false ? $dt : null;
    }

    /**
     * @return array<string, int>
     */
    public function allForProduct(int $productId): array
    {
        $registry = new LocationRegistry();
        $stock = [];

        foreach ($registry->allActive() as $location) {
            $stock[$location['code']] = $this->get($productId, $location['code']);
        }

        return $stock;
    }

    /**
     * Find a product variation ID by SKU.
     */
    public function findProductIdBySku(string $sku): ?int
    {
        $productId = wc_get_product_id_by_sku($sku);

        return $productId > 0 ? $productId : null;
    }
}
