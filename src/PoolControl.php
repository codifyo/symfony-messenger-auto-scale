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
}
