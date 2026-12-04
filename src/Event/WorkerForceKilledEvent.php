<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/**
 * A worker still running after the stop deadline of its pool was killed (maybe in the middle of a message).
 *
 * Dispatched by the supervisor (PSR-14 event dispatcher), e.g. to feed metrics.
 */
final class WorkerForceKilledEvent
{
    public function __construct(
        public readonly string $poolName,
        public readonly ?int $pid,
        public readonly int $stopDeadline,
    ) {
    }
}
