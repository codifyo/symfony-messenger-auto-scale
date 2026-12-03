<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\WorkerPoolControl;
use Psr\Log\LogLevel;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Represents a collection of worker processes that are scaled/managed
 * according to the pool config and the size of the combined queue for all the receivers.
 *
 * @template TProcess of mixed process reference of the process manager
 */
final class WorkerPool
{
    public const DEFAULT_HEARTBEAT_INTERVAL = 60;

    /** @var list<TProcess> */
    private array $procs = [];

    /** @var array<string, mixed>|null */
    private ?array $autoScaleState = null;
    private int $timeSinceLastHeartBeat = 0;

    /** @param ProcessManager<TProcess> $processManager */
    public function __construct(
        private readonly string $name,
        private readonly MessageCountAwareInterface $getMessageCount,
        private readonly WorkerPoolControl $poolControl,
        private readonly ProcessManager $processManager,
        private readonly AutoScale $autoScale,
        private readonly EventLogger $logger,
        private readonly PoolConfig $poolConfig,
    ) {
    }

    public function manage(?int $timeSinceLastCallInSeconds): void
    {
        $poolConfig = $this->poolControl->getPoolConfig() ?: $this->poolConfig;
        $sizeOfQueues = $this->getMessageCount->getMessageCount();

        if ($this->poolControl->shouldStop()) {
            $this->stop();

            return;
        }

        $this->beatHeart($poolConfig, $sizeOfQueues, $timeSinceLastCallInSeconds);
        $this->refreshDeadProcs();

        $resp = ($this->autoScale)(new AutoScaleRequest($this->autoScaleState, $timeSinceLastCallInSeconds, $this->numProcs(), $sizeOfQueues, $poolConfig));
        $this->scaleTo($resp->expectedNumProcs());
        $this->autoScaleState = $resp->state();
    }

    /**
     * Stops all the workers of the pool. The processes are stopped even if the pool control (e.g. a Redis cache)
     * fails: a supervisor must never leave orphan workers behind.
     */
    public function stop(): void
    {
        if (0 === $this->numProcs() && PoolStatus::Stopped === $this->poolControl->getStatus()) {
            return;
        }

        $this->logEvent('Stopping Pool', 'stopping');
        try {
            $this->poolControl->updateStatus(PoolStatus::Stopping);
        } finally {
            $this->stopAllProcesses();
        }

        $this->poolControl->scaleWorkers(0);
        $this->logEvent('Pool stopped', 'stopped');
        $this->poolControl->updateStatus(PoolStatus::Stopped);
    }

    /** Kills every worker process without touching the pool control. */
    private function stopAllProcesses(): void
    {
        while ([] !== $this->procs) {
            $procRef = $this->procs[\count($this->procs) - 1];
            array_pop($this->procs);
            $this->processManager->killProcess($procRef);
            $this->logEvent('Scaling down worker pool', 'scale', ['direction' => 'down']);
        }
    }

    private function beatHeart(PoolConfig $poolConfig, int $sizeOfQueues, ?int $timeSinceLastCallInSeconds): void
    {
        $heartBeatInterval = $poolConfig->heartbeatInterval() ?? self::DEFAULT_HEARTBEAT_INTERVAL;
        $this->timeSinceLastHeartBeat += $timeSinceLastCallInSeconds ?: 0;

        if ($this->timeSinceLastHeartBeat >= $heartBeatInterval) {
            $this->timeSinceLastHeartBeat = 0;
        }

        if (0 !== $this->timeSinceLastHeartBeat) {
            return;
        }

        $this->poolControl->scaleWorkers($this->numProcs());
        $this->poolControl->updateStatus(PoolStatus::Running, $sizeOfQueues);
        $this->logEvent('Running', 'running', ['sizeOfQueues' => $sizeOfQueues], LogLevel::DEBUG);
    }

    /** Scales up or down to the expected num procs */
    private function scaleTo(int $expectedNumProcs): void
    {
        while ($expectedNumProcs > $this->numProcs()) {
            $this->scaleUp();
        }
        while ($expectedNumProcs < $this->numProcs()) {
            $this->scaleDown();
        }
    }

    private function scaleDown(): void
    {
        if ([] === $this->procs) {
            return;
        }

        $procRef = $this->procs[\count($this->procs) - 1];
        array_pop($this->procs);
        $this->processManager->killProcess($procRef);
        $this->logEvent('Scaling down worker pool', 'scale', ['direction' => 'down']);
        $this->poolControl->scaleWorkers($this->numProcs());
    }

    private function scaleUp(): void
    {
        $proc = $this->processManager->createProcess();
        $this->procs[] = $proc;
        $this->logEvent('Scaling up worker pool', 'scale', ['direction' => 'up']);
        $this->poolControl->scaleWorkers($this->numProcs());
    }

    /**
     * @param array<string, mixed> $context
     * @param LogLevel::*          $level
     */
    private function logEvent(string $message, string $event, array $context = [], string $level = LogLevel::INFO): void
    {
        $this->logger->logEvent($message, 'pool_'.$event, array_merge([
            'num_procs' => $this->numProcs(),
            'pool' => $this->name,
        ], $context), $level);
    }

    private function numProcs(): int
    {
        return \count($this->procs);
    }

    /** if any of our procs got killed for some reason, we'll need to start up a replacement proc */
    private function refreshDeadProcs(): void
    {
        $procs = [];
        foreach ($this->procs as $proc) {
            if ($this->processManager->isProcessRunning($proc)) {
                $procs[] = $proc;
                continue;
            }

            $this->logEvent('Restarting Process', 'restart_proc', [
                'pid' => $this->processManager->getPid($proc),
                'termination' => $this->processManager->getTerminationDetails($proc)->toArray(),
            ], LogLevel::WARNING);
            $this->processManager->killProcess($proc);
            $procs[] = $this->processManager->createProcess();
        }
        $this->procs = $procs;
    }
}
