<?php

declare(strict_types=1);

namespace MMInventory\Reconciliation;

final class Reporter
{
    private DiscrepancyStore $store;

    public function __construct(?DiscrepancyStore $store = null)
    {
        $this->store = $store ?? new DiscrepancyStore();
    }

    /**
     * Export reconciliation rows as Markdown for operations teams.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetch(?string $locationId, ?string $sku, ?string $from, ?string $to): array
    {
        return $this->store->query($locationId, $sku, $from, $to);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function toMarkdown(array $rows): string
    {
        $lines = [
            '# Inventory Reconciliation Report',
            '',
            '| SKU | Location | Woo Qty | ERP Qty | Delta | Reconciled At |',
            '| --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($rows as $row) {
            $lines[] = sprintf(
                '| %s | %s | %d | %d | %d | %s |',
                $row['sku'] ?? '',
                $row['location_id'] ?? '',
                (int) ($row['woo_qty'] ?? 0),
                (int) ($row['erp_qty'] ?? 0),
                (int) ($row['delta'] ?? 0),
                $row['reconciled_at'] ?? ''
            );
        }

        if (count($rows) === 0) {
            $lines[] = '';
            $lines[] = '_No discrepancies found for the selected filters._';
        }

        return implode("\n", $lines);
    }
}
