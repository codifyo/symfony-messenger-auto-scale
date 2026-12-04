<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/**
 * Workers keep crashing right after starting: no worker is started for a while.
 *
 * Dispatched by the supervisor (PSR-14 event dispatcher), e.g. to feed metrics.
 */
final class WorkerRestartsDelayedEvent
{
    public function __construct(
        public readonly string $poolName,
        public readonly int $crashStreak,
        public readonly int $delaySeconds,
    ) {
    }
}
