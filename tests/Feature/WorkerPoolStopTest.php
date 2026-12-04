<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Codifyo\SymfonyMessengerAutoScale\EventLogger;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager\MockProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\TestLogger;
use Codifyo\SymfonyMessengerAutoScale\WorkerPool;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Graceful stops: busy workers, stop deadline, scale down. One message per worker (message_rate: 1). */
final class WorkerPoolStopTest extends TestCase
{
    private MockProcessManager $processManager;
    private StaticGetMessageCount $messageCount;
    private InMemoryPoolControl $poolControl;
    private TestLogger $logger;
    private float $now = 1000.0;

    protected function setUp(): void
    {
        $this->processManager = new MockProcessManager();
        $this->messageCount = new StaticGetMessageCount();
        $this->poolControl = new InMemoryPoolControl();
        $this->logger = new TestLogger();
    }

    #[Test]
    public function scaling_down_stops_an_idle_worker_first(): void
    {
        $pool = $this->createPool();
        $this->messageCount->messageCount = 3;
        $pool->manage(null);
        $this->processManager->startMessage(3);
        $this->processManager->startMessage(2);

        $this->messageCount->messageCount = 2;
        $pool->manage(null);

        $this->assertSame([2, 3], $this->runningPids());
        $this->assertSame(2, $this->poolControl->getNumWorkers());
    }

    #[Test]
    public function scaling_down_a_busy_worker_lets_it_finish_its_message(): void
    {
        $pool = $this->createPool();
        $this->messageCount->messageCount = 1;
        $pool->manage(null);
        $this->processManager->startMessage(1);

        $this->messageCount->messageCount = 0;
        $pool->manage(null);

        // Asked to stop, still running until its message is done; not counted as a worker of the pool anymore.
        $this->assertSame([1], $this->runningPids());
        $this->assertSame(0, $this->poolControl->getNumWorkers());

        $this->processManager->finishMessage(1);
        $pool->manage(null);
        $this->assertSame([], $this->runningPids());
        $this->assertSame([], $this->processManager->getForceKilled());
    }

    #[Test]
    public function stopping_waits_for_the_busy_workers_without_deadline(): void
    {
        $pool = $this->createRunningPool(3);
        $this->processManager->startMessage(2);

        $this->assertSame(1, $pool->beginStop());
        $this->assertFalse($pool->awaitStopped());
        $this->assertSame(PoolStatus::Stopping, $this->poolControl->getStatus());

        $this->now += 3600;
        $this->assertFalse($pool->awaitStopped(), 'Without stop_deadline, a busy worker is never killed.');
        $this->assertSame([2], $this->runningPids());

        $this->processManager->finishMessage(2);
        $this->assertTrue($pool->awaitStopped());
        $this->assertSame(PoolStatus::Stopped, $this->poolControl->getStatus());
        $this->assertSame([], $this->processManager->getForceKilled());
        $this->assertNotSame([], $this->logs('Waiting for workers to finish their message'));
    }

    #[Test]
    public function stopping_kills_the_workers_still_busy_after_the_stop_deadline(): void
    {
        $pool = $this->createRunningPool(2, ['stop_deadline' => 30]);
        $this->processManager->startMessage(1);
        $pool->beginStop();

        $this->now += 29;
        $this->assertFalse($pool->awaitStopped());

        ++$this->now;
        $this->assertTrue($pool->awaitStopped());
        $this->assertSame([1], $this->processManager->getForceKilled());
        $this->assertSame([], $this->runningPids());
        $this->assertCount(1, $this->logs('Killing a worker still running after the stop deadline'));
    }

    #[Test]
    public function a_stop_deadline_of_zero_kills_the_busy_workers_immediately(): void
    {
        $pool = $this->createRunningPool(2, ['stop_deadline' => 0]);
        $this->processManager->startMessage(2);

        $pool->stop();

        $this->assertSame([2], $this->processManager->getForceKilled());
        $this->assertSame(PoolStatus::Stopped, $this->poolControl->getStatus());
    }

    #[Test]
    public function the_stop_deadline_counts_from_the_given_start(): void
    {
        $pool = $this->createRunningPool(1, ['stop_deadline' => 30]);
        $this->processManager->startMessage(1);

        // The supervisor started stopping its pools 30 seconds ago.
        $pool->beginStop($this->now - 30);

        $this->assertTrue($pool->awaitStopped());
        $this->assertSame([1], $this->processManager->getForceKilled());
    }

    #[Test]
    public function a_restart_waits_for_the_busy_workers_before_starting_new_ones(): void
    {
        $pool = $this->createRunningPool(2);
        $this->processManager->startMessage(1);

        $this->poolControl->restart();
        $pool->manage(1);
        $pool->manage(1);
        $this->assertSame([1], $this->runningPids(), 'No new worker while the busy one finishes its message.');

        $this->processManager->finishMessage(1);
        $pool->manage(1);
        $pool->manage(1);
        $this->assertSame([3, 4], $this->runningPids());
        $this->assertSame(PoolStatus::Running, $this->poolControl->getStatus());
    }

    #[Test]
    public function workers_crashing_right_after_starting_are_restarted_with_a_growing_delay(): void
    {
        $pool = $this->createRunningPool(1);

        // First quick crash: restarted immediately.
        $this->processManager->stopProcess(1);
        $pool->manage(1);
        $this->assertSame([2], $this->runningPids());

        // Second quick crash: 1 second without worker.
        $this->processManager->stopProcess(2);
        $pool->manage(1);
        $this->assertSame([], $this->runningPids());
        $this->now += 0.5;
        $pool->manage(1);
        $this->assertSame([], $this->runningPids());
        $this->now += 0.5;
        $pool->manage(1);
        $this->assertSame([3], $this->runningPids());

        // Third quick crash: 2 seconds.
        $this->processManager->stopProcess(3);
        $pool->manage(1);
        $this->now += 1.9;
        $pool->manage(1);
        $this->assertSame([], $this->runningPids());
        $this->now += 0.1;
        $pool->manage(1);
        $this->assertSame([4], $this->runningPids());

        $this->assertSame([['warning', 1], ['warning', 2]], $this->restartDelays());
    }

    #[Test]
    public function a_crash_streak_is_reported_as_an_error_and_capped(): void
    {
        $pool = $this->createRunningPool(1);
        $lastPid = 1;

        for ($crash = 1; $crash <= 9; ++$crash) {
            $this->processManager->stopProcess($lastPid);
            $pool->manage(1);
            if ([] === $this->runningPids()) {
                // The restart is delayed: wait for it.
                $this->now += WorkerPool::MAX_RESTART_DELAY;
                $pool->manage(1);
            }
            $pids = $this->runningPids();
            $this->assertCount(1, $pids);
            $lastPid = $pids[0];
            ++$this->now; // dies again 1 second after its start
        }

        $this->assertSame([
            ['warning', 1], ['warning', 2], ['warning', 4], ['error', 8], ['error', 16], ['error', 32], ['error', 60], ['error', 60],
        ], $this->restartDelays());
    }

    #[Test]
    public function a_worker_dying_after_running_for_a_while_resets_the_crash_streak(): void
    {
        $pool = $this->createRunningPool(1);
        $this->processManager->stopProcess(1);
        $pool->manage(1);

        // Worker 2 runs for a minute, then dies: not a crash, restarted immediately.
        $this->now += 60;
        $this->processManager->stopProcess(2);
        $pool->manage(1);

        $this->assertSame([3], $this->runningPids());
        $this->assertSame([], $this->restartDelays());
    }

    /** @return list<array{mixed, mixed}> level and delay of each "restart delayed" log */
    private function restartDelays(): array
    {
        return array_map(static function (array $record): array {
            $context = $record['context']['messenger_auto_scale_event_pool_restart_delayed_context'] ?? null;

            return [$record['level'], \is_array($context) ? $context['delay_seconds'] ?? null : null];
        }, $this->logs('Workers keep crashing right after starting, delaying the restarts'));
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return WorkerPool<int>
     */
    private function createPool(array $attributes = []): WorkerPool
    {
        return new WorkerPool(
            'test',
            $this->messageCount,
            $this->poolControl,
            $this->processManager,
            new QueueSizeMessageRateAutoScale(),
            new EventLogger($this->logger),
            new PoolConfig(null, null, 1, 5, 60, $attributes),
            $this->processManager,
            fn (): float => $this->now,
        );
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return WorkerPool<int>
     */
    private function createRunningPool(int $numProcs, array $attributes = []): WorkerPool
    {
        $pool = $this->createPool($attributes);
        $this->messageCount->messageCount = $numProcs;
        $pool->manage(null);
        $this->assertSame(range(1, $numProcs), $this->runningPids());

        return $pool;
    }

    /** @return list<int> */
    private function runningPids(): array
    {
        $pids = array_map(static fn (array $proc): int => $proc['id'], array_filter($this->processManager->getProcs(), static fn (array $proc): bool => $proc['isRunning']));
        sort($pids);

        return $pids;
    }

    /** @return list<array{level: mixed, message: string, context: array<mixed>}> */
    private function logs(string $message): array
    {
        return array_values(array_filter($this->logger->records, static fn (array $record): bool => $message === $record['message']));
    }
}
