<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Codifyo\SymfonyMessengerAutoScale\EventLogger;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl\FailingPoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager\MockProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\TestLogger;
use Codifyo\SymfonyMessengerAutoScale\WorkerPool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class WorkerPoolTest extends TestCase
{
    private StaticGetMessageCount $getMessageCount;
    private MockProcessManager $procManager;
    private TestLogger $testLogger;
    private EventLogger $logger;
    private AutoScale $autoScale;
    private InMemoryPoolControl $poolControl;
    /** @var WorkerPool<int> */
    private WorkerPool $workerPool;

    protected function setUp(): void
    {
        $this->getMessageCount = new StaticGetMessageCount();
        $this->procManager = new MockProcessManager();
        $this->testLogger = new TestLogger();
        $this->logger = new EventLogger($this->testLogger);
        $this->poolControl = new InMemoryPoolControl();
    }

    #[Test]
    public function can_start_a_worker_pool(): void
    {
        $this->given_the_unprocessed_message_count_is(5);
        $this->given_there_is_a_queue_size_auto_scale();
        $this->given_the_worker_pool_is_created();
        $this->when_the_worker_pool_is_managed();
        $this->then_the_total_running_procs_is(5);
        $this->then_the_pool_control_status_is(PoolStatus::Running);
    }

    #[Test]
    public function restarting_a_worker_pool_stops_on_first_manage(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_the_pool_control_requests_a_restart();
        $this->when_the_worker_pool_is_managed();
        $this->then_the_total_running_procs_is(0);
        $this->then_the_pool_control_status_is(PoolStatus::Stopped);
    }

    #[Test]
    public function restarting_a_worker_pool_restarts_on_second_manage(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_the_pool_control_requests_a_restart();
        $this->when_the_worker_pool_is_managed_n_times([null, null]);
        $this->then_the_total_running_procs_is(5);
        $this->then_the_pool_control_status_is(PoolStatus::Running);
    }

    #[Test]
    public function stopping_a_worker_pool(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->when_the_worker_pool_is_stopped();
        $this->then_the_total_running_procs_is(0);
        $this->then_the_pool_control_status_is(PoolStatus::Stopped);
    }

    #[Test]
    public function refreshing_dead_procs(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_a_proc_is_killed(3);
        $this->when_the_worker_pool_is_managed();
        $this->then_the_total_running_procs_is(5);
    }

    #[Test]
    public function stopping_a_worker_pool_kills_the_workers_even_if_the_pool_control_fails(): void
    {
        $poolControl = new FailingPoolControl();
        $this->given_the_unprocessed_message_count_is(3);
        $workerPool = new WorkerPool('test', $this->getMessageCount, $poolControl, $this->procManager, new QueueSizeMessageRateAutoScale(), $this->logger, (new PoolConfig())->withMessageRate(1));
        $workerPool->manage(null);
        $this->assertCount(3, $this->procManager->getProcs());

        $poolControl->failFromNow();
        try {
            $workerPool->stop();
            $this->fail('The failure of the pool control should be reported.');
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->procManager->getProcs());
    }

    #[Test]
    public function logs_a_warning_with_the_termination_details_when_a_worker_dies(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_a_proc_is_killed(3);
        $this->when_the_worker_pool_is_managed();

        $restartLogs = array_values(array_filter($this->testLogger->records, static fn (array $record): bool => 'Restarting Process' === $record['message']));
        $this->assertCount(1, $restartLogs);
        $this->assertSame(LogLevel::WARNING, $restartLogs[0]['level']);
        $context = $restartLogs[0]['context'];
        $this->assertIsArray($context['messenger_auto_scale_event_pool_restart_proc_context'] ?? null);
        $eventContext = $context['messenger_auto_scale_event_pool_restart_proc_context'];
        // The lifetime depends on the real clock.
        $this->assertIsFloat($eventContext['lifetime_seconds'] ?? null);
        unset($eventContext['lifetime_seconds']);
        $this->assertSame('pool_restart_proc', $context['messenger_auto_scale_event'] ?? null);
        $this->assertEquals([
            'num_procs' => 5,
            'pool' => 'test',
            'pid' => 3,
            'termination' => ['exit_code' => 1, 'signal' => null, 'lifetime_seconds' => null],
            'crash_streak' => 1,
        ], $eventContext);
    }

    #[DataProvider('provide_for_scaling_procs')]
    #[Test]
    public function can_scale_procs_to_meet_autoscale_expectations(int $expectedNumProcs): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_the_unprocessed_message_count_is($expectedNumProcs);
        $this->when_the_worker_pool_is_managed();
        $this->then_the_total_running_procs_is($expectedNumProcs);
    }

    public static function provide_for_scaling_procs(): \Iterator
    {
        yield 'scale up' => [6];
        yield 'scale down' => [5];
    }

    #[Test]
    public function can_maintain_state_to_auto_scale(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5, function (): void {
            $this->given_there_is_a_queue_size_auto_scale();
            $this->given_there_is_a_wrapping_debouncing_auto_scale();
        });
        $this->given_the_unprocessed_message_count_is(6);
        $this->when_the_worker_pool_is_managed_n_times([1, 1]);
        $this->then_the_total_running_procs_is(5);
    }

    #[Test]
    public function performs_heart_beats(): void
    {
        $this->given_there_is_a_running_worker_pool_with_num_procs(5);
        $this->given_the_unprocessed_message_count_is(5);
        $this->given_the_pool_control_has_been_reset();
        $this->when_the_worker_pool_is_managed_n_times([10, 40, 10]);
        $this->then_the_total_running_procs_is(5);
        $this->then_the_pool_control_status_is(PoolStatus::Running);
        $this->then_the_last_heartbeat_log_should_match([
            'num_procs' => 5,
            'pool' => 'test',
            'sizeOfQueues' => 5,
        ]);
    }

    private function given_the_unprocessed_message_count_is(int $messageCount): void
    {
        $this->getMessageCount->messageCount = $messageCount;
    }

    private function given_the_worker_pool_is_created(): void
    {
        $this->workerPool = new WorkerPool(
            'test',
            $this->getMessageCount,
            $this->poolControl,
            $this->procManager,
            $this->autoScale,
            $this->logger,
            (new PoolConfig())->withMessageRate(1)->withScaleUpThresholdSeconds(5)
        );
    }

    private function given_there_is_a_running_worker_pool_with_num_procs(int $numProcs = 5, ?callable $initAutoScale = null): void
    {
        $this->given_the_unprocessed_message_count_is($numProcs);
        ($initAutoScale ?? function (): void {
            $this->given_there_is_a_queue_size_auto_scale();
        })();
        $this->given_the_worker_pool_is_created();
        $this->when_the_worker_pool_is_managed();
    }

    private function given_there_is_a_queue_size_auto_scale(): void
    {
        $this->autoScale = new QueueSizeMessageRateAutoScale();
    }

    private function given_there_is_a_wrapping_debouncing_auto_scale(): void
    {
        $this->autoScale = new DebouncingAutoScale($this->autoScale);
    }

    private function given_the_pool_control_requests_a_restart(): void
    {
        $this->poolControl->restart();
    }

    private function given_a_proc_is_killed(int $procId): void
    {
        $this->procManager->stopProcess($procId);
    }

    /** A pool control could potentially be reset for ephemerally backed pool control stores */
    private function given_the_pool_control_has_been_reset(): void
    {
        $this->poolControl->scaleWorkers(0);
        $this->poolControl->resume();
        $this->poolControl->updateStatus(PoolStatus::Stopped);
    }

    private function when_the_worker_pool_is_stopped(): void
    {
        $this->workerPool->stop();
    }

    private function when_the_worker_pool_is_managed(?int $timeSinceLastCallSeconds = null): void
    {
        $this->workerPool->manage($timeSinceLastCallSeconds);
    }

    /** @param list<int|null> $listOtTimeSinceLastSeconds */
    private function when_the_worker_pool_is_managed_n_times(array $listOtTimeSinceLastSeconds): void
    {
        foreach ($listOtTimeSinceLastSeconds as $timeSinceLastCallSeconds) {
            $this->workerPool->manage($timeSinceLastCallSeconds);
        }
    }

    private function then_the_total_running_procs_is(int $numProcs): void
    {
        $this->assertCount(
            $numProcs,
            array_filter($this->procManager->getProcs(), static fn (array $proc): bool => $proc['isRunning'])
        );
        $this->assertEquals($numProcs, $this->poolControl->getNumWorkers());
    }

    private function then_the_pool_control_status_is(PoolStatus $status): void
    {
        $this->assertEquals($status, $this->poolControl->getStatus());
    }

    /** @param array<string, mixed> $expectedContext */
    private function then_the_last_heartbeat_log_should_match(array $expectedContext): void
    {
        $heartbeatLogs = array_filter($this->testLogger->records, static fn (array $record): bool => 'Running' === $record['message']);
        $record = end($heartbeatLogs);
        $this->assertNotFalse($record, 'No heartbeat was logged.');
        $this->assertEquals($expectedContext, $record['context']['messenger_auto_scale_event_pool_running_context']);
    }
}
