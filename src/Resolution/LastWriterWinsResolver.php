<?php

declare(strict_types=1);

namespace MMInventory\Resolution;

use MMInventory\Exceptions\ConflictException;
use MMInventory\Locations\StockRepository;

final class LastWriterWinsResolver implements ResolverInterface
{
    private StockRepository $stock;

    public function __construct(?StockRepository $stock = null)
    {
        $this->stock = $stock ?? new StockRepository();
    }

    /**
     * Source system is authoritative. Newer source_timestamp wins.
     *
     * @throws ConflictException
     */
    public function resolve(
        int $productId,
        string $locationCode,
        int $incomingQty,
        int $existingQty,
        \DateTimeImmutable $sourceTimestamp,
        string $mode
    ): int {
        if ($mode !== 'absolute') {
            throw new ConflictException('Last-writer-wins requires absolute mode payloads.');
        }

        $lastUpdated = $this->stock->getLastUpdated($productId, $locationCode);

        if ($lastUpdated !== null && $lastUpdated > $sourceTimestamp) {
            throw new ConflictException(
                sprintf(
                    'Stale update rejected. Local timestamp %s is newer than source %s.',
                    $lastUpdated->format('c'),
                    $sourceTimestamp->format('c')
                )
            );
        }

        return max(0, $incomingQty);
    }
}
