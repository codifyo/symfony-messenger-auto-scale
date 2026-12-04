<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;

/**
 * Access to the PoolControl from the Worker which
 * actually dictates and responds to state change requests.
 */
interface WorkerPoolControl extends PoolControl
{
    public function scaleWorkers(int $numWorkers): void;

    public function updateStatus(PoolStatus $poolStatus, ?int $sizeOfQueues = null): void;

    /** Number of consecutive workers that crashed right after starting (0: no ongoing crash). */
    public function updateCrashStreak(int $crashStreak): void;
}
