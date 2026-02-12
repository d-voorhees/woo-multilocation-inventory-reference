<?php

declare(strict_types=1);

namespace MMInventory\Resolution;

use MMInventory\Exceptions\ConflictException;

final class DeltaMergeResolver implements ResolverInterface
{
    /**
     * Apply delta from source. Absolute mode is converted to delta against existing.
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
        if ($mode === 'delta') {
            return max(0, $existingQty + $incomingQty);
        }

        if ($mode === 'absolute') {
            $delta = $incomingQty - $existingQty;

            return max(0, $existingQty + $delta);
        }

        throw new ConflictException('Unknown payload mode for delta merge.');
    }
}
