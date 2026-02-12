<?php

declare(strict_types=1);

namespace MMInventory\Resolution;

interface ResolverInterface
{
    /**
     * Resolve stock update conflict and return the quantity to persist.
     *
     * @throws \MMInventory\Exceptions\ConflictException
     */
    public function resolve(
        int $productId,
        string $locationCode,
        int $incomingQty,
        int $existingQty,
        \DateTimeImmutable $sourceTimestamp,
        string $mode
    ): int;
}
