<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\ActorPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\WorkerPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;

/**
 * Pool control simulating a failing storage (e.g. Redis unreachable) once {@see self::failFrom()} is called, or
 * from the N-th call to getPoolConfig() (i.e. the N-th time the pool is managed).
 */
final class FailingPoolControl implements ActorPoolControl, WorkerPoolControl, PoolControlFactory
{
    private readonly InMemoryPoolControl $inner;
    private bool $failing = false;
    private int $getPoolConfigCalls = 0;

    public function __construct(private readonly ?int $failOnManageNumber = null)
    {
        $this->inner = new InMemoryPoolControl();
    }

    public function failFromNow(): void
    {
        $this->failing = true;
    }

    public function createForWorker(string $poolName): WorkerPoolControl
    {
        return $this;
    }

    public function createForActor(string $poolName): ActorPoolControl
    {
        return $this;
    }

    public function getStatus(): PoolStatus
    {
        $this->failIfNeeded();

        return $this->inner->getStatus();
    }

    public function getNumWorkers(): int
    {
        $this->failIfNeeded();

        return $this->inner->getNumWorkers();
    }

    public function getSizeOfQueues(): ?int
    {
        $this->failIfNeeded();

        return $this->inner->getSizeOfQueues();
    }

    public function getPoolConfig(): ?PoolConfig
    {
        ++$this->getPoolConfigCalls;
        if (null !== $this->failOnManageNumber && $this->getPoolConfigCalls >= $this->failOnManageNumber) {
            $this->failing = true;
        }
        $this->failIfNeeded();

        return $this->inner->getPoolConfig();
    }

    public function getHost(): ?string
    {
        $this->failIfNeeded();

        return $this->inner->getHost();
    }

    public function getLastUpdateTime(): ?float
    {
        $this->failIfNeeded();

        return $this->inner->getLastUpdateTime();
    }

    public function getCrashStreak(): int
    {
        $this->failIfNeeded();

        return $this->inner->getCrashStreak();
    }

    public function updateCrashStreak(int $crashStreak): void
    {
        $this->failIfNeeded();
        $this->inner->updateCrashStreak($crashStreak);
    }

    public function shouldStop(): bool
    {
        $this->failIfNeeded();

        return $this->inner->shouldStop();
    }

    public function scaleWorkers(int $numWorkers): void
    {
        $this->failIfNeeded();
        $this->inner->scaleWorkers($numWorkers);
    }

    public function updateStatus(PoolStatus $poolStatus, ?int $sizeOfQueues = null): void
    {
        $this->failIfNeeded();
        $this->inner->updateStatus($poolStatus, $sizeOfQueues);
    }

    public function updatePoolConfig(?PoolConfig $poolConfig): void
    {
        $this->failIfNeeded();
        $this->inner->updatePoolConfig($poolConfig);
    }

    public function restart(): void
    {
        $this->failIfNeeded();
        $this->inner->restart();
    }

    public function pause(): void
    {
        $this->failIfNeeded();
        $this->inner->pause();
    }

    public function resume(): void
    {
        $this->failIfNeeded();
        $this->inner->resume();
    }

    private function failIfNeeded(): void
    {
        if ($this->failing) {
            throw new \RuntimeException('The pool control storage is unreachable.');
        }
    }
}
