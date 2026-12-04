<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/** The supervisor of a pool did not update it for several heartbeats: it is probably gone. */
final class PoolStaleAlert
{
    public function __construct(
        public readonly string $poolName,
        public readonly ?float $lastUpdateTime,
        public readonly ?string $host,
    ) {
    }
}
