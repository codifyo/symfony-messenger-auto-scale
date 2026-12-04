<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolScaledEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolStoppedEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerForceKilledEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerRestartedEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerRestartsDelayedEvent;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\WorkerPoolControl;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Represents a collection of worker processes that are scaled/managed
 * according to the pool config and the size of the combined queue for all the receivers.
 *
 * Workers are stopped gracefully: they receive SIGTERM and a messenger worker finishes the message it is handling
 * before exiting. The pool never blocks while they finish; after "stop_deadline" seconds (none by default), the ones
 * still running are killed.
 *
 * @template TProcess of mixed process reference of the process manager
 */
final class WorkerPool
{
    public const DEFAULT_HEARTBEAT_INTERVAL = 60;

    /** Interval between two warnings about workers still finishing their message while the pool stops. */
    private const STOP_WARNING_INTERVAL = 30;

    /** A worker dying sooner than this after its start crashed (bad configuration, unreachable service…). */
    public const QUICK_CRASH_SECONDS = 10;

    /** Maximum delay before restarting workers that keep crashing. */
    public const MAX_RESTART_DELAY = 60;

    /** Number of consecutive quick crashes reported as an error. */
    public const CRASH_STREAK_ERROR = 5;

    /** @var list<TProcess> running workers */
    private array $procs = [];

    /** @var list<float> start time of each running worker (same order as) */
    private array $procStartedAt = [];

    /** Consecutive quick crashes of the workers, and the time of the last one. */
    private int $crashStreak = 0;
    private ?float $lastCrashAt = null;

    /** No worker is started before this time (after repeated quick crashes). */
    private float $startDelayedUntil = 0.0;

    /** @var list<array{process: TProcess, stoppingSince: float}> workers asked to stop, not exited yet */
    private array $stoppingProcs = [];

    /** @var array<string, mixed>|null */
    private ?array $autoScaleState = null;
    private int $timeSinceLastHeartBeat = 0;

    /** Beat at the next management, e.g. once the pool runs again after a stop, so that its status is up to date. */
    private bool $heartBeatDue = false;

    /** Whether the whole pool is stopping (restart, pause or shutdown). */
    private bool $isStopping = false;
    private ?float $lastStopWarningAt = null;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /**
     * @param ProcessManager<TProcess> $processManager
     * @param (\Closure(): float)|null $clock          current time in seconds (microtime by default)
     */
    public function __construct(
        private readonly string $name,
        private readonly MessageCountAwareInterface $getMessageCount,
        private readonly WorkerPoolControl $poolControl,
        private readonly ProcessManager $processManager,
        private readonly AutoScale $autoScale,
        private readonly EventLogger $logger,
        private readonly PoolConfig $poolConfig,
        private readonly ?BusyWorkerManager $busyWorkerManager = null,
        ?\Closure $clock = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    public function manage(?int $timeSinceLastCallInSeconds): void
    {
        $poolConfig = $this->currentPoolConfig();
        $sizeOfQueues = $this->getMessageCount->getMessageCount();

        $this->reapStoppingProcesses($poolConfig->stopDeadline());

        // A restart or a pause in progress: wait for the workers to finish their message.
        if ($this->isStopping && !$this->awaitStopped()) {
            return;
        }

        if ($this->poolControl->shouldStop()) {
            $this->beginStop();
            $this->awaitStopped();

            return;
        }

        $this->beatHeart($poolConfig, $sizeOfQueues, $timeSinceLastCallInSeconds);
        $this->refreshDeadProcs();

        $resp = ($this->autoScale)(new AutoScaleRequest($this->autoScaleState, $timeSinceLastCallInSeconds, $this->numProcs(), $sizeOfQueues, $poolConfig));
        $previousNumProcs = $this->numProcs();
        $this->scaleTo($resp->expectedNumProcs());
        if ($previousNumProcs !== $this->numProcs()) {
            $this->eventDispatcher?->dispatch(new PoolScaledEvent($this->name, $previousNumProcs, $this->numProcs(), $sizeOfQueues));
        }
        $this->autoScaleState = $resp->state();
    }

    /**
     * Stops all the workers of the pool and waits for them (until the stop deadline).
     */
    public function stop(): void
    {
        $this->beginStop();
        while (!$this->awaitStopped()) {
            usleep(100_000);
        }
    }

    /**
     * First phase of a stop: asks every worker to stop (SIGTERM), without waiting. The processes are signaled even if
     * the pool control (e.g. a Redis cache) fails: a supervisor must never leave orphan workers behind.
     *
     * @param float|null $startedAt start of the stop, for the stop deadline (now by default); the supervisor gives the
     *                              same one to all its pools so that their deadlines overlap
     *
     * @return int the number of workers still running
     */
    public function beginStop(?float $startedAt = null): int
    {
        if (!$this->isStopping) {
            if (0 === $this->numProcs() && [] === $this->stoppingProcs && PoolStatus::Stopped === $this->poolControl->getStatus()) {
                return 0;
            }

            $this->isStopping = true;
            $this->lastStopWarningAt = null;
            $this->logEvent('Stopping Pool', 'stopping');
            try {
                $this->poolControl->updateStatus(PoolStatus::Stopping);
            } finally {
                $stoppingSince = $startedAt ?? ($this->clock)();
                while ([] !== $this->procs) {
                    array_pop($this->procStartedAt);
                    $this->terminate(array_pop($this->procs), $stoppingSince);
                }
            }
        }

        $this->reapStoppingProcesses($this->stopDeadline());

        return \count($this->stoppingProcs);
    }

    /**
     * Second phase of a stop, without blocking: checks whether the workers exited, kills the ones still running after
     * the stop deadline, and marks the pool stopped once they are all gone.
     *
     * @return bool whether the pool is stopped
     */
    public function awaitStopped(): bool
    {
        if (!$this->isStopping) {
            return true;
        }

        $this->reapStoppingProcesses($this->stopDeadline());
        if ([] !== $this->stoppingProcs) {
            $this->warnAboutStoppingProcesses();

            return false;
        }

        $this->isStopping = false;
        $this->heartBeatDue = true;
        $this->poolControl->scaleWorkers(0);
        $this->logEvent('Pool stopped', 'stopped');
        $this->eventDispatcher?->dispatch(new PoolStoppedEvent($this->name));
        $this->poolControl->updateStatus(PoolStatus::Stopped);

        return true;
    }

    private function currentPoolConfig(): PoolConfig
    {
        return $this->poolControl->getPoolConfig() ?: $this->poolConfig;
    }

    /** Forgets the stopping workers that exited, and kills the ones still running after the stop deadline. */
    private function reapStoppingProcesses(?int $stopDeadline): void
    {
        $now = ($this->clock)();
        $stillStopping = [];
        foreach ($this->stoppingProcs as $stoppingProc) {
            if (!$this->processManager->isProcessRunning($stoppingProc['process'])) {
                continue;
            }

            if (null !== $stopDeadline && $now - $stoppingProc['stoppingSince'] >= $stopDeadline) {
                $this->logEvent('Killing a worker still running after the stop deadline', 'force_kill', [
                    'pid' => $this->processManager->getPid($stoppingProc['process']),
                    'stop_deadline' => $stopDeadline,
                ], LogLevel::WARNING);
                $this->processManager->forceKillProcess($stoppingProc['process']);
                $this->eventDispatcher?->dispatch(new WorkerForceKilledEvent($this->name, $this->processManager->getPid($stoppingProc['process']), $stopDeadline));
                continue;
            }

            $stillStopping[] = $stoppingProc;
        }
        $this->stoppingProcs = $stillStopping;
    }

    private function warnAboutStoppingProcesses(): void
    {
        $now = ($this->clock)();
        if (null !== $this->lastStopWarningAt && $now - $this->lastStopWarningAt < self::STOP_WARNING_INTERVAL) {
            return;
        }
        $this->lastStopWarningAt = $now;
        // Keep the status of the pool fresh while it waits (it would look stale otherwise). Best effort: a failing pool
        // control must not interrupt the wait for the workers.
        try {
            $this->poolControl->updateStatus(PoolStatus::Stopping);
        } catch (\Throwable) {
        }

        $this->logEvent('Waiting for workers to finish their message', 'stopping_wait', [
            'pids' => array_map(fn (array $stoppingProc): ?int => $this->processManager->getPid($stoppingProc['process']), $this->stoppingProcs),
            'stop_deadline' => $this->stopDeadline(),
        ], LogLevel::WARNING);
    }

    /** Seconds before killing the workers that do not stop, null to wait for them indefinitely. */
    private function stopDeadline(): ?int
    {
        try {
            return $this->currentPoolConfig()->stopDeadline();
        } catch (\Throwable) {
            // The pool control is failing: the workers must still be stopped.
            return $this->poolConfig->stopDeadline();
        }
    }

    /** @param TProcess $process */
    private function terminate(mixed $process, float $stoppingSince): void
    {
        $this->processManager->terminateProcess($process);
        $this->stoppingProcs[] = ['process' => $process, 'stoppingSince' => $stoppingSince];
        $this->logEvent('Scaling down worker pool', 'scale', [
            'direction' => 'down',
            'pid' => $this->processManager->getPid($process),
        ]);
    }

    private function beatHeart(PoolConfig $poolConfig, int $sizeOfQueues, ?int $timeSinceLastCallInSeconds): void
    {
        $heartBeatInterval = $poolConfig->heartbeatInterval() ?? self::DEFAULT_HEARTBEAT_INTERVAL;
        $this->timeSinceLastHeartBeat += $timeSinceLastCallInSeconds ?: 0;

        if ($this->timeSinceLastHeartBeat >= $heartBeatInterval || $this->heartBeatDue) {
            $this->timeSinceLastHeartBeat = 0;
            $this->heartBeatDue = false;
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
        // Workers keep crashing right after starting: wait before starting new ones.
        while ($expectedNumProcs > $this->numProcs() && !$this->isStartDelayed()) {
            $this->scaleUp();
        }
        while ($expectedNumProcs < $this->numProcs()) {
            $this->scaleDown();
        }
    }

    /** Stops one worker, an idle one when possible (the most recently started first). */
    private function scaleDown(): void
    {
        if ([] === $this->procs) {
            return;
        }

        $index = \count($this->procs) - 1;
        for ($i = \count($this->procs) - 1; $i >= 0; --$i) {
            $pid = $this->processManager->getPid($this->procs[$i]);
            if (null === $this->busyWorkerManager || null === $pid || !$this->busyWorkerManager->isProcessBusy($pid)) {
                $index = $i;
                break;
            }
        }

        $process = $this->procs[$index];
        array_splice($this->procs, $index, 1);
        array_splice($this->procStartedAt, $index, 1);
        $this->terminate($process, ($this->clock)());
        $this->poolControl->scaleWorkers($this->numProcs());
    }

    private function scaleUp(): void
    {
        $this->startProcess();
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

    private function startProcess(): void
    {
        $this->procs[] = $this->processManager->createProcess();
        $this->procStartedAt[] = ($this->clock)();
    }

    private function isStartDelayed(): bool
    {
        return ($this->clock)() < $this->startDelayedUntil;
    }

    /**
     * Replaces the workers that died. A worker dying right after its start crashed: after the first quick crash, the
     * pool waits 1, 2, 4… up to MAX_RESTART_DELAY seconds before starting workers again, instead of restarting them
     * in a loop.
     */
    private function refreshDeadProcs(): void
    {
        $now = ($this->clock)();
        // No crash for a while: the workers are stable again.
        if ($this->crashStreak > 0 && null !== $this->lastCrashAt && $now - $this->lastCrashAt > self::MAX_RESTART_DELAY + self::QUICK_CRASH_SECONDS) {
            $this->crashStreak = 0;
            $this->poolControl->updateCrashStreak(0);
        }
        $procs = [];
        $procStartedAt = [];
        $deadProcs = 0;
        foreach ($this->procs as $index => $proc) {
            if ($this->processManager->isProcessRunning($proc)) {
                $procs[] = $proc;
                $procStartedAt[] = $this->procStartedAt[$index] ?? $now;
                continue;
            }

            $lifetime = $now - ($this->procStartedAt[$index] ?? $now);
            $this->recordDeath($lifetime, $now);
            $termination = $this->processManager->getTerminationDetails($proc);
            $this->logEvent('Restarting Process', 'restart_proc', [
                'pid' => $this->processManager->getPid($proc),
                'termination' => $termination->toArray(),
                'lifetime_seconds' => round($lifetime, 3),
                'crash_streak' => $this->crashStreak,
            ], LogLevel::WARNING);
            $this->eventDispatcher?->dispatch(new WorkerRestartedEvent($this->name, $this->processManager->getPid($proc), $termination, $lifetime, $this->crashStreak));
            $this->processManager->killProcess($proc);
            ++$deadProcs;
        }
        $this->procs = $procs;
        $this->procStartedAt = $procStartedAt;

        if (0 === $deadProcs) {
            return;
        }

        // Shared with the alert command (WorkersCrashingAlert).
        $this->poolControl->updateCrashStreak($this->crashStreak);

        if ($this->crashStreak >= 2) {
            $delay = min(self::MAX_RESTART_DELAY, 2 ** ($this->crashStreak - 2));
            $this->startDelayedUntil = $now + $delay;
            $this->logEvent('Workers keep crashing right after starting, delaying the restarts', 'restart_delayed', [
                'crash_streak' => $this->crashStreak,
                'delay_seconds' => $delay,
            ], $this->crashStreak >= self::CRASH_STREAK_ERROR ? LogLevel::ERROR : LogLevel::WARNING);
            $this->eventDispatcher?->dispatch(new WorkerRestartsDelayedEvent($this->name, $this->crashStreak, $delay));

            return;
        }

        // A single crash: restart immediately.
        for ($i = 0; $i < $deadProcs; ++$i) {
            $this->startProcess();
        }
    }

    private function recordDeath(float $lifetime, float $now): void
    {
        // No crash for a while: start counting again.
        if (null !== $this->lastCrashAt && $now - $this->lastCrashAt > self::MAX_RESTART_DELAY + self::QUICK_CRASH_SECONDS) {
            $this->crashStreak = 0;
        }

        if ($lifetime < self::QUICK_CRASH_SECONDS) {
            ++$this->crashStreak;
            $this->lastCrashAt = $now;
        } else {
            $this->crashStreak = 0;
        }
    }
}
