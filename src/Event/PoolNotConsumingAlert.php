<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

use Codifyo\SymfonyMessengerAutoScale\PoolStatus;

/**
 * Messages are waiting while the pool is not running (stopped, paused, or its supervisor is gone).
 * $stopRequested tells whether it was paused on purpose (messenger-auto-scale:pool:pause).
 */
final class PoolNotConsumingAlert
{
    public function __construct(
        public readonly string $poolName,
        public readonly int $pendingMessages,
        public readonly PoolStatus $status,
        public readonly bool $stale,
        public readonly bool $stopRequested,
    ) {
    }
}
