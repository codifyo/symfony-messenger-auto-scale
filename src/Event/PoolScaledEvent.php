<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/**
 * The number of workers of a pool changed (scale up or down).
 *
 * Dispatched by the supervisor (PSR-14 event dispatcher), e.g. to feed metrics.
 */
final class PoolScaledEvent
{
    public function __construct(
        public readonly string $poolName,
        public readonly int $previousNumProcs,
        public readonly int $numProcs,
        public readonly int $sizeOfQueues,
    ) {
    }
}
