<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\BusyWorker;

/**
 * Tracks which worker processes are handling a message.
 *
 * Workers mark themselves busy/idle (see {@see WorkerBusyGuard}); the supervisor uses it to stop idle workers first
 * when scaling down, and the drain-status command to tell whether a container can be stopped safely.
 */
interface BusyWorkerManager
{
    /** Marks the current process as handling a message. */
    public function markBusy(): void;

    /** Marks the current process as idle. */
    public function markIdle(): void;

    /** Whether the process is alive and handling a message. */
    public function isProcessBusy(int $pid): bool;

    /**
     * The processes handling a message. Markers of processes that are gone are not returned (a stale marker would
     * make a drain wait forever).
     *
     * @return list<int>
     */
    public function busyPids(): array;

    /** Removes the stale markers: the one of the current process and those of processes that are gone. */
    public function cleanup(): void;
}
