<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager\TerminationDetails;

/**
 * A worker died and was replaced (or will be, after a delay when workers keep crashing).
 *
 * Dispatched by the supervisor (PSR-14 event dispatcher), e.g. to feed metrics.
 */
final class WorkerRestartedEvent
{
    public function __construct(
        public readonly string $poolName,
        public readonly ?int $pid,
        public readonly TerminationDetails $termination,
        public readonly float $lifetimeSeconds,
        public readonly int $crashStreak,
    ) {
    }
}
