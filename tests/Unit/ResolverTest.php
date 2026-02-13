<?php

declare(strict_types=1);

namespace MMInventory\Tests\Unit;

use MMInventory\Resolution\DeltaMergeResolver;
use MMInventory\Resolution\LastWriterWinsResolver;
use MMInventory\Locations\StockRepository;
use PHPUnit\Framework\TestCase;

final class ResolverTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['mm_test_meta'] = [];
    }

    public function testLastWriterWinsAcceptsNewerTimestamp(): void
    {
        $stock = new StockRepository();
        $productId = 100;
        $stock->set($productId, 'LOC-001', 5, new \DateTimeImmutable('2026-01-01T10:00:00Z'));

        $resolver = new LastWriterWinsResolver($stock);
        $result = $resolver->resolve(
            $productId,
            'LOC-001',
            10,
            5,
            new \DateTimeImmutable('2026-01-01T11:00:00Z'),
            'absolute'
        );

        $this->assertSame(10, $result);
    }

    public function testLastWriterWinsRejectsStaleTimestamp(): void
    {
        $stock = new StockRepository();
        $productId = 101;
        $stock->set($productId, 'LOC-001', 5, new \DateTimeImmutable('2026-01-01T12:00:00Z'));

        $resolver = new LastWriterWinsResolver($stock);

        $this->expectException(\MMInventory\Exceptions\ConflictException::class);
        $resolver->resolve(
            $productId,
            'LOC-001',
            10,
            5,
            new \DateTimeImmutable('2026-01-01T11:00:00Z'),
            'absolute'
        );
    }

    public function testDeltaMergeAppliesDelta(): void
    {
        $resolver = new DeltaMergeResolver();
        $result = $resolver->resolve(
            1,
            'LOC-001',
            -2,
            8,
            new \DateTimeImmutable('now'),
            'delta'
        );

        $this->assertSame(6, $result);
    }

    public function testDeltaMergeConvertsAbsoluteToDelta(): void
    {
        $resolver = new DeltaMergeResolver();
        $result = $resolver->resolve(
            1,
            'LOC-001',
            12,
            8,
            new \DateTimeImmutable('now'),
            'absolute'
        );

        $this->assertSame(12, $result);
    }
}
