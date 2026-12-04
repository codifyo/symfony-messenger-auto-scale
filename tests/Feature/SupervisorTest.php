<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\ProcessManagerFactory;
use Codifyo\SymfonyMessengerAutoScale\Supervisor;
use Codifyo\SymfonyMessengerAutoScale\SupervisorControl\SupervisorControl;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl\FailingPoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager\MockProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\TestLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

final class SupervisorTest extends TestCase
{
    protected function tearDown(): void
    {
        // Supervisor::run() registers signal handlers in the test process: restore the default ones.
        if (\function_exists('pcntl_signal')) {
            pcntl_signal(\SIGTERM, \SIG_DFL);
            pcntl_signal(\SIGINT, \SIG_DFL);
        }
    }

    #[Test]
    public function stops_the_workers_when_managing_a_pool_fails(): void
    {
        $processManager = new MockProcessManager();
        // First iteration: the pool scales up to 2 workers; second iteration: the storage fails.
        $poolControl = new FailingPoolControl(failOnManageNumber: 2);
        $logger = new TestLogger();

        $supervisor = new Supervisor(
            $this->createProcessManagerFactory($processManager),
            $poolControl,
            new ArrayContainer(['sales' => new StaticGetMessageCount(2)]),
            [new SupervisorPoolConfig('sales', (new PoolConfig())->withMessageRate(1), ['sales'])],
            null,
            $logger,
        );

        try {
            $supervisor->run();
            $this->fail('The failure of the pool control should stop the supervisor.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The pool control storage is unreachable.', $exception->getMessage());
        }

        $this->assertSame(2, $this->countScaleUps($logger), 'The pool should have started 2 workers.');
        $this->assertSame([], $processManager->getProcs(), 'All the workers should have been stopped.');
    }

    #[Test]
    public function warns_when_no_receiver_of_a_pool_can_count_its_messages(): void
    {
        $logger = new TestLogger();
        $uncountable = new class implements ReceiverInterface {
            public function get(): iterable
            {
                return [];
            }

            public function ack(Envelope $envelope): void
            {
            }

            public function reject(Envelope $envelope): void
            {
            }
        };

        $supervisor = new Supervisor(
            $this->createProcessManagerFactory(new MockProcessManager()),
            new FailingPoolControl(failOnManageNumber: 1),
            new ArrayContainer(['sales' => new StaticGetMessageCount(), 'sync' => $uncountable]),
            [
                new SupervisorPoolConfig('sales', new PoolConfig(), ['sales']),
                new SupervisorPoolConfig('sync', new PoolConfig(), ['sync']),
            ],
            null,
            $logger,
        );

        try {
            $supervisor->run();
        } catch (\RuntimeException) {
            // The failing pool control stops the supervisor at the first iteration.
        }

        $warnings = array_values(array_filter($logger->records, static fn (array $record): bool => 'pool_uncountable_receivers' === ($record['context']['messenger_auto_scale_event'] ?? null)));
        $this->assertCount(1, $warnings);
        $this->assertSame('sync', $warnings[0]['context']['pool']);
        $this->assertSame(LogLevel::WARNING, $warnings[0]['level']);
    }

    #[Test]
    public function the_stop_deadlines_of_the_pools_overlap(): void
    {
        $processManager = new MockProcessManager();
        // Asks to stop at the first check, once the workers started a (never ending) message.
        $supervisorControl = new class($processManager) implements SupervisorControl {
            public function __construct(private readonly MockProcessManager $processManager)
            {
            }

            public function requestShutdown(?string $host = null): void
            {
            }

            public function isShutdownRequested(string $host, float $since): bool
            {
                foreach ($this->processManager->getProcs() as $proc) {
                    $this->processManager->startMessage($proc['id']);
                }

                return true;
            }
        };
        $poolConfig = new PoolConfig(null, null, 1, 5, 60, ['stop_deadline' => 2]);
        $supervisor = new Supervisor(
            $this->createProcessManagerFactory($processManager),
            new InMemoryPoolControlFactory(),
            new ArrayContainer(['a' => new StaticGetMessageCount(1), 'b' => new StaticGetMessageCount(1)]),
            [new SupervisorPoolConfig('a', $poolConfig, ['a']), new SupervisorPoolConfig('b', $poolConfig, ['b'])],
            null,
            null,
            null,
            $processManager,
            $supervisorControl,
        );

        $startedAt = microtime(true);
        $supervisor->run();
        $duration = microtime(true) - $startedAt;

        // 1 second of management, then both busy workers are killed after the common 2 seconds deadline (not 2 + 2).
        $this->assertSame([1, 2], $processManager->getForceKilled());
        $this->assertSame([], $processManager->getProcs());
        $this->assertLessThan(4.5, $duration);
    }

    private function createProcessManagerFactory(MockProcessManager $processManager): ProcessManagerFactory
    {
        return new class($processManager) implements ProcessManagerFactory {
            public function __construct(private readonly MockProcessManager $processManager)
            {
            }

            public function createFromSupervisorPoolConfig(SupervisorPoolConfig $config): MockProcessManager
            {
                return $this->processManager;
            }
        };
    }

    private function countScaleUps(TestLogger $logger): int
    {
        return \count(array_filter($logger->records, static fn (array $record): bool => 'Scaling up worker pool' === $record['message']));
    }
}
