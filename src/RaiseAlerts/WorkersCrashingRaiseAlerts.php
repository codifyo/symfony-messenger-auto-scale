<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\Event\WorkersCrashingAlert;
use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Codifyo\SymfonyMessengerAutoScale\WorkerPool;

/** Raises a WorkersCrashingAlert when the workers of a pool crashed WorkerPool::CRASH_STREAK_ERROR times in a row. */
final class WorkersCrashingRaiseAlerts implements RaiseAlerts
{
    public function __construct(private readonly PoolControlFactory $poolControlFactory)
    {
    }

    /** @return list<WorkersCrashingAlert> */
    public function __invoke(SupervisorPoolConfig $poolConfig): iterable
    {
        $crashStreak = $this->poolControlFactory->createForActor($poolConfig->name())->getCrashStreak();

        return $crashStreak >= WorkerPool::CRASH_STREAK_ERROR ? [new WorkersCrashingAlert($poolConfig->name(), $crashStreak)] : [];
    }
}
