<?php

declare(strict_types=1);

namespace MMInventory\Tests\Unit;

use MMInventory\Reconciliation\Reporter;
use PHPUnit\Framework\TestCase;

final class ReconcilerTest extends TestCase
{
    public function testMarkdownExportFormatsRows(): void
    {
        $reporter = new Reporter();
        $markdown = $reporter->toMarkdown([
            [
                'sku' => 'DEMO-SKU-001',
                'location_id' => 'LOC-001',
                'woo_qty' => 10,
                'erp_qty' => 8,
                'delta' => 2,
                'reconciled_at' => '2026-06-18 00:00:00',
            ],
        ]);

        $this->assertStringContainsString('# Inventory Reconciliation Report', $markdown);
        $this->assertStringContainsString('DEMO-SKU-001', $markdown);
        $this->assertStringContainsString('| 10 | 8 | 2 |', $markdown);
    }

    public function testMarkdownExportHandlesEmptyRows(): void
    {
        $reporter = new Reporter();
        $markdown = $reporter->toMarkdown([]);

        $this->assertStringContainsString('No discrepancies found', $markdown);
    }
}
