<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\ProcessManagerFactory;
use Codifyo\SymfonyMessengerAutoScale\Supervisor;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl\FailingPoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager\MockProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\TestLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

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
