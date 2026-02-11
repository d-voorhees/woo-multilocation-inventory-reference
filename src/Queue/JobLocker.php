<?php

declare(strict_types=1);

namespace MMInventory\Queue;

final class JobLocker
{
    private const LOCK_PREFIX = 'mm_inv_lock_';

    private const DEFAULT_TTL = 120;

    /**
     * Acquire a per-product lock.
     *
     * @return bool True if lock acquired
     */
    public function acquire(int $productId, int $ttlSeconds = self::DEFAULT_TTL): bool
    {
        $key = $this->lockKey($productId);

        if (get_transient($key) !== false) {
            return false;
        }

        set_transient($key, time(), $ttlSeconds);

        return true;
    }

    /**
     * Release a per-product lock.
     */
    public function release(int $productId): void
    {
        delete_transient($this->lockKey($productId));
    }

    /**
     * Execute callback while holding lock, or return false if lock unavailable.
     *
     * @template T
     * @param callable(): T $callback
     * @return T|false
     */
    public function withLock(int $productId, callable $callback, int $ttlSeconds = self::DEFAULT_TTL): mixed
    {
        if (! $this->acquire($productId, $ttlSeconds)) {
            return false;
        }

        try {
            return $callback();
        } finally {
            $this->release($productId);
        }
    }

    private function lockKey(int $productId): string
    {
        return self::LOCK_PREFIX . $productId;
    }
}
