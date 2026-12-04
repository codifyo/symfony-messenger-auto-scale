<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;

final class InMemoryPoolControl implements ActorPoolControl, WorkerPoolControl
{
    private int $numWorkers;
    private PoolStatus $status;
    private bool $shouldStop;
    private bool $shouldPause;
    private ?int $sizeOfQueues = null;
    private ?string $host = null;
    private ?float $lastUpdateTime = null;
    private int $crashStreak = 0;

    public function __construct(private ?PoolConfig $poolConfig = null)
    {
        $this->numWorkers = 0;
        $this->status = PoolStatus::Stopped;
        $this->shouldStop = false;
        $this->shouldPause = false;
    }

    public function getStatus(): PoolStatus
    {
        return $this->status;
    }

    public function getNumWorkers(): int
    {
        return $this->numWorkers;
    }

    public function getSizeOfQueues(): ?int
    {
        return $this->sizeOfQueues;
    }

    public function getHost(): ?string
    {
        return $this->host;
    }

    public function getLastUpdateTime(): ?float
    {
        return $this->lastUpdateTime;
    }

    public function getCrashStreak(): int
    {
        return $this->crashStreak;
    }

    public function updateCrashStreak(int $crashStreak): void
    {
        $this->crashStreak = $crashStreak;
    }

    public function getPoolConfig(): ?PoolConfig
    {
        return $this->poolConfig;
    }

    public function shouldStop(): bool
    {
        return $this->shouldStop || $this->shouldPause;
    }

    public function scaleWorkers(int $numWorkers): void
    {
        $this->numWorkers = $numWorkers;
    }

    public function updatePoolConfig(?PoolConfig $poolConfig): void
    {
        $this->poolConfig = $poolConfig;
    }

    public function restart(): void
    {
        $this->shouldStop = true;
    }

    public function pause(): void
    {
        $this->shouldPause = true;
    }

    public function resume(): void
    {
        $this->shouldPause = false;
    }

    public function updateStatus(PoolStatus $poolStatus, ?int $sizeOfQueues = null): void
    {
        $this->status = $poolStatus;
        $this->shouldStop = false;
        $this->sizeOfQueues = $sizeOfQueues;
        $this->host = (string) gethostname();
        $this->lastUpdateTime = microtime(true);
    }
}
