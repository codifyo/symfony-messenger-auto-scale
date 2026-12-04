<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\WorkerPool;

/**
 * Tells whether the state of a pool is stale: its supervisor did not update it for several heartbeats (the supervisor
 * was killed, its machine is gone…), so its status and number of workers cannot be trusted anymore.
 */
final class PoolHealth
{
    /** Number of missed heartbeats before the state of a pool is considered stale. */
    public const MISSED_HEARTBEATS = 3;

    /** @param float|null $now Unix time, now by default */
    public static function isStale(PoolControl $poolControl, PoolConfig $poolConfig, ?float $now = null): bool
    {
        // A stopped (or paused) pool is not updated anymore, and that is expected.
        if (PoolStatus::Stopped === $poolControl->getStatus()) {
            return false;
        }

        $lastUpdateTime = $poolControl->getLastUpdateTime();
        if (null === $lastUpdateTime) {
            return true;
        }

        $heartbeatInterval = $poolConfig->heartbeatInterval() ?? WorkerPool::DEFAULT_HEARTBEAT_INTERVAL;

        return ($now ?? microtime(true)) - $lastUpdateTime > self::MISSED_HEARTBEATS * max(1, $heartbeatInterval);
    }
}
