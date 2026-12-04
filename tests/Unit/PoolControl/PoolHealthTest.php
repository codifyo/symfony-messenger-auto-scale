<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\PoolHealth;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PoolHealthTest extends TestCase
{
    #[Test]
    public function a_running_pool_is_stale_after_three_missed_heartbeats(): void
    {
        $poolControl = new InMemoryPoolControl();
        $poolControl->updateStatus(PoolStatus::Running);
        $updatedAt = $poolControl->getLastUpdateTime();
        $this->assertNotNull($updatedAt);
        $poolConfig = new PoolConfig(attributes: ['heartbeat_interval' => 10]);

        $this->assertFalse(PoolHealth::isStale($poolControl, $poolConfig, $updatedAt + 30));
        $this->assertTrue(PoolHealth::isStale($poolControl, $poolConfig, $updatedAt + 31));
    }

    #[Test]
    public function the_default_heartbeat_interval_is_used_when_not_configured(): void
    {
        $poolControl = new InMemoryPoolControl();
        $poolControl->updateStatus(PoolStatus::Running);
        $updatedAt = $poolControl->getLastUpdateTime();
        $this->assertNotNull($updatedAt);

        $this->assertFalse(PoolHealth::isStale($poolControl, new PoolConfig(), $updatedAt + 180));
        $this->assertTrue(PoolHealth::isStale($poolControl, new PoolConfig(), $updatedAt + 181));
    }

    #[Test]
    public function a_stopped_pool_is_never_stale(): void
    {
        $poolControl = new InMemoryPoolControl();
        $poolControl->updateStatus(PoolStatus::Stopped);

        $this->assertFalse(PoolHealth::isStale($poolControl, new PoolConfig(), microtime(true) + 86400));
    }
}
