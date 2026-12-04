<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\SupervisorControl;

/**
 * Shutdown requests to the supervisors, shared between processes (the messenger-auto-scale:shutdown command and the
 * running supervisors).
 *
 * A request is a timestamp: a supervisor stops when a request is more recent than its own start, so an old request
 * never prevents a supervisor from starting.
 */
interface SupervisorControl
{
    /** @param string|null $host the host of the supervisors to stop, null for all of them */
    public function requestShutdown(?string $host = null): void;

    /** Whether the supervisors of all hosts or of this host were asked to stop after the given time. */
    public function isShutdownRequested(string $host, float $since): bool;
}
