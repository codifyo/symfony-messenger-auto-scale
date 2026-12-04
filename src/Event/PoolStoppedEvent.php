<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/**
 * All the workers of a pool stopped (shutdown, pause or restart).
 *
 * Dispatched by the supervisor (PSR-14 event dispatcher), e.g. to feed metrics.
 */
final class PoolStoppedEvent
{
    public function __construct(
        public readonly string $poolName,
    ) {
    }
}
