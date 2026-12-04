<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

/** The workers of a pool keep crashing right after starting (bad configuration, unreachable service…). */
final class WorkersCrashingAlert
{
    public function __construct(
        public readonly string $poolName,
        public readonly int $crashStreak,
    ) {
    }
}
