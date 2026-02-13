<?php

declare(strict_types=1);

namespace MMInventory\Tests\Unit;

use MMInventory\Queue\JobLocker;
use PHPUnit\Framework\TestCase;

final class JobLockerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['mm_test_transients'] = [];
    }

    public function testAcquireAndRelease(): void
    {
        $locker = new JobLocker();

        $this->assertTrue($locker->acquire(42));
        $this->assertFalse($locker->acquire(42));
        $locker->release(42);
        $this->assertTrue($locker->acquire(42));
    }

    public function testWithLockExecutesCallback(): void
    {
        $locker = new JobLocker();
        $result = $locker->withLock(99, static fn (): int => 7);

        $this->assertSame(7, $result);
        $this->assertTrue($locker->acquire(99));
    }

    public function testWithLockReturnsFalseWhenLocked(): void
    {
        $locker = new JobLocker();
        $locker->acquire(77);

        $result = $locker->withLock(77, static fn (): int => 1);

        $this->assertFalse($result);
    }
}
