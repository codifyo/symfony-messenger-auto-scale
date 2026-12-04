<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

interface PoolControl
{
    public function getStatus(): PoolStatus;

    public function getNumWorkers(): int;

    public function getSizeOfQueues(): ?int;

    public function getPoolConfig(): ?PoolConfig;

    public function shouldStop(): bool;

    /** Hostname of the supervisor that last updated the status of the pool. */
    public function getHost(): ?string;

    /** Unix time of the last status update of the pool by its supervisor (heartbeat), null if never updated. */
    public function getLastUpdateTime(): ?float;

    /** Number of consecutive workers that crashed right after starting, as last reported by the supervisor. */
    public function getCrashStreak(): int;
}
