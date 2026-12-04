<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolScaledEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolStoppedEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerForceKilledEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerRestartedEvent;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkerRestartsDelayedEvent;
use Codifyo\SymfonyMessengerAutoScale\EventLogger;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager\MockProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\TestLogger;
use Codifyo\SymfonyMessengerAutoScale\WorkerPool;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

/** Events dispatched by the pools, e.g. to feed metrics. */
final class WorkerPoolEventsTest extends TestCase
{
    private MockProcessManager $processManager;
    private StaticGetMessageCount $messageCount;
    private InMemoryPoolControl $poolControl;
    private float $now = 1000.0;

    /** @var list<object> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->processManager = new MockProcessManager();
        $this->messageCount = new StaticGetMessageCount();
        $this->poolControl = new InMemoryPoolControl();
    }

    #[Test]
    public function dispatches_an_event_when_the_number_of_workers_changes(): void
    {
        $pool = $this->createPool();
        $this->messageCount->messageCount = 3;
        $pool->manage(null);
        $pool->manage(null);
        $this->messageCount->messageCount = 1;
        $pool->manage(null);

        $this->assertEquals([
            new PoolScaledEvent('sales', 0, 3, 3),
            new PoolScaledEvent('sales', 3, 1, 1),
        ], $this->events);
    }

    #[Test]
    public function dispatches_events_when_workers_crash_and_restarts_are_delayed(): void
    {
        $pool = $this->createPool();
        $this->messageCount->messageCount = 1;
        $pool->manage(null);
        $this->events = [];

        $this->processManager->stopProcess(1);
        $pool->manage(1);
        $this->processManager->stopProcess(2);
        $pool->manage(1);

        $events = $this->dispatchedEvents();
        $this->assertCount(3, $events);
        $this->assertInstanceOf(WorkerRestartedEvent::class, $events[0]);
        $this->assertSame(['sales', 1, 1], [$events[0]->poolName, $events[0]->pid, $events[0]->crashStreak]);
        $this->assertInstanceOf(WorkerRestartedEvent::class, $events[1]);
        $this->assertSame(2, $events[1]->crashStreak);
        $this->assertEquals(new WorkerRestartsDelayedEvent('sales', 2, 1), $events[2]);
        $this->assertSame(2, $this->poolControl->getCrashStreak(), 'The crash streak is shared with the alerts.');

        // Stable again after a while: the streak is reset.
        $this->now += WorkerPool::MAX_RESTART_DELAY + WorkerPool::QUICK_CRASH_SECONDS + 1;
        $pool->manage(1);
        $this->assertSame(0, $this->poolControl->getCrashStreak());
    }

    #[Test]
    public function dispatches_events_when_a_worker_is_killed_and_the_pool_stopped(): void
    {
        $pool = $this->createPool(['stop_deadline' => 0]);
        $this->messageCount->messageCount = 1;
        $pool->manage(null);
        $this->processManager->startMessage(1);
        $this->events = [];

        $pool->stop();

        $this->assertEquals([
            new WorkerForceKilledEvent('sales', 1, 0),
            new PoolStoppedEvent('sales'),
        ], $this->events);
    }

    /** @return list<object> */
    private function dispatchedEvents(): array
    {
        return $this->events;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return WorkerPool<int>
     */
    private function createPool(array $attributes = []): WorkerPool
    {
        $events = &$this->events;
        $eventDispatcher = new class($events) implements EventDispatcherInterface {
            /** @param list<object> $events */
            public function __construct(private array &$events)
            {
            }

            public function dispatch(object $event): object
            {
                $this->events[] = $event;

                return $event;
            }
        };

        return new WorkerPool(
            'sales',
            $this->messageCount,
            $this->poolControl,
            $this->processManager,
            new QueueSizeMessageRateAutoScale(),
            new EventLogger(new TestLogger()),
            new PoolConfig(null, null, 1, 5, 60, $attributes),
            $this->processManager,
            fn (): float => $this->now,
            $eventDispatcher,
        );
    }
}
