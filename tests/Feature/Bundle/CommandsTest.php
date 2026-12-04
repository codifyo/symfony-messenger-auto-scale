<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle;

use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\SupervisorControl\SupervisorControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

final class CommandsTest extends TestCase
{
    private ?TestKernel $kernel = null;

    /** @var callable|null */
    private $previousExceptionHandler;

    private string|false $previousShellVerbosity = false;

    protected function setUp(): void
    {
        $this->previousExceptionHandler = set_exception_handler(null);
        set_exception_handler($this->previousExceptionHandler);

        // phpunit.xml.dist sets SHELL_VERBOSITY=-1 (quiet). Recent Symfony versions isolate it in ApplicationTester,
        // Symfony 6.4.0 does not: use the normal verbosity to read the output of the commands.
        $this->previousShellVerbosity = getenv('SHELL_VERBOSITY');
        $this->setShellVerbosity('0');
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->setShellVerbosity(false === $this->previousShellVerbosity ? null : $this->previousShellVerbosity);

        // The console application registers an exception handler (as KernelTestCase does, restore the previous one).
        for ($i = 0; $i < 10; ++$i) {
            $currentHandler = set_exception_handler(null);
            restore_exception_handler();
            if ($currentHandler === $this->previousExceptionHandler) {
                break;
            }
            restore_exception_handler();
        }
    }

    /** @return \Iterator<string, array{string, string}> */
    public static function provide_commands(): \Iterator
    {
        yield 'consume' => ['messenger-auto-scale:consume', 'krak:auto-scale:consume'];
        yield 'alert' => ['messenger-auto-scale:alert', 'krak:auto-scale:alert'];
        yield 'pool:pause' => ['messenger-auto-scale:pool:pause', 'krak:auto-scale:pool:pause'];
        yield 'pool:restart' => ['messenger-auto-scale:pool:restart', 'krak:auto-scale:pool:restart'];
        yield 'pool:resume' => ['messenger-auto-scale:pool:resume', 'krak:auto-scale:pool:resume'];
        yield 'pool:status' => ['messenger-auto-scale:pool:status', 'krak:auto-scale:pool:status'];
    }

    #[DataProvider('provide_commands')]
    #[Test]
    public function commands_are_named_messenger_auto_scale_with_their_krak_name_as_alias(string $name, string $krakName): void
    {
        $application = $this->createApplication();

        $command = $application->find($name);

        self::assertSame($name, $command->getName());
        self::assertSame([$krakName], $command->getAliases());
        self::assertSame($command, $application->find($krakName));
    }

    #[Test]
    public function running_a_command_by_its_name_does_not_warn(): void
    {
        $tester = $this->runCommand('messenger-auto-scale:pool:status');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('catalog', $tester->getDisplay());
        self::assertStringNotContainsString('deprecated', $tester->getDisplay());
    }

    #[Test]
    public function running_a_command_by_its_krak_alias_warns_about_the_deprecation(): void
    {
        $tester = $this->runCommand('krak:auto-scale:pool:status');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('catalog', $tester->getDisplay());
        self::assertStringContainsString(
            'The "krak:auto-scale:pool:status" command is deprecated, use "messenger-auto-scale:pool:status" instead.',
            $tester->getDisplay()
        );
    }

    #[Test]
    public function pool_commands_act_on_the_shared_pool_control(): void
    {
        $application = $this->createApplication();
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'messenger-auto-scale:pool:pause', 'names' => ['catalog']]);
        self::assertStringContainsString('Pausing Pool: catalog', $tester->getDisplay());

        $tester->run(['command' => 'messenger-auto-scale:pool:status']);
        self::assertMatchesRegularExpression('/catalog\s*\|.*\|\s*1\s*\|/', $tester->getDisplay(), 'The paused pool should stop.');
    }

    #[Test]
    public function pool_status_flags_a_pool_whose_supervisor_stopped_updating_it(): void
    {
        $application = $this->createApplication();
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'messenger-auto-scale:pool:status']);
        self::assertStringContainsString('never', $tester->getDisplay());

        // A supervisor reported the pool running, then disappeared an hour ago.
        // Private cache pool, reachable through the test container (framework.test).
        $testContainer = $this->bootedKernel()->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $testContainer);
        $cache = $testContainer->get('test.pool_control');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->save($cache->getItem('messenger_auto_scale_consumer_control_catalog_status')->set(PoolStatus::Running));
        $cache->save($cache->getItem('messenger_auto_scale_consumer_control_catalog_updated_at')->set(microtime(true) - 3600));

        $tester->run(['command' => 'messenger-auto-scale:pool:status']);
        self::assertStringContainsString('running (stale)', $tester->getDisplay());
        self::assertStringContainsString('60min ago', $tester->getDisplay());
    }

    private function setShellVerbosity(?string $verbosity): void
    {
        if (null === $verbosity) {
            putenv('SHELL_VERBOSITY');
            unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

            return;
        }

        putenv('SHELL_VERBOSITY='.$verbosity);
        $_ENV['SHELL_VERBOSITY'] = $_SERVER['SHELL_VERBOSITY'] = $verbosity;
    }

    private function runCommand(string $name): ApplicationTester
    {
        $tester = new ApplicationTester($this->createApplication());
        $tester->run(['command' => $name]);

        return $tester;
    }

    #[Test]
    public function pool_config_overrides_the_configuration_of_a_pool_until_reset(): void
    {
        $tester = new ApplicationTester($this->createApplication());

        $tester->run(['command' => 'messenger-auto-scale:pool:config']);
        self::assertSame(0, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/catalog\s*\|\s*none\s*\|\s*none\s*\|\s*100\s*\|\s*5s\s*\|\s*60s\s*\|\s*no\s*\|/', $tester->getDisplay());

        $tester->run(['command' => 'messenger-auto-scale:pool:config', 'names' => ['catalog'], '--max-procs' => '10', '--message-rate' => '50', '--scale-down-threshold' => '30']);
        self::assertSame(0, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/catalog\s*\|\s*none\s*\|\s*10\s*\|\s*50\s*\|\s*5s\s*\|\s*30s\s*\|\s*yes\s*\|/', $tester->getDisplay());

        // The override is kept and can be completed.
        $tester->run(['command' => 'messenger-auto-scale:pool:config', '--min-procs' => '2', '--max-procs' => 'none']);
        self::assertMatchesRegularExpression('/catalog\s*\|\s*2\s*\|\s*none\s*\|\s*50\s*\|\s*5s\s*\|\s*30s\s*\|\s*yes\s*\|/', $tester->getDisplay());

        $tester->run(['command' => 'messenger-auto-scale:pool:config', '--reset' => true]);
        self::assertMatchesRegularExpression('/catalog\s*\|\s*none\s*\|\s*none\s*\|\s*100\s*\|\s*5s\s*\|\s*60s\s*\|\s*no\s*\|/', $tester->getDisplay());
    }

    #[Test]
    public function pool_config_rejects_invalid_values(): void
    {
        // Executed directly: the error is thrown instead of being logged by the console application.
        $tester = new CommandTester($this->createApplication()->find('messenger-auto-scale:pool:config'));

        foreach ([
            [['--message-rate' => '0'], 'The --message-rate option must be a positive integer, "0" given.'],
            [['--max-procs' => 'many'], 'The --max-procs option must be a non-negative integer or "none", "many" given.'],
            [['--reset' => true, '--max-procs' => '3'], 'The --reset option cannot be combined with other options.'],
        ] as [$options, $expectedMessage]) {
            try {
                $tester->execute($options);
                self::fail('The options should be rejected: '.json_encode($options));
            } catch (InvalidOptionException $exception) {
                self::assertSame($expectedMessage, $exception->getMessage());
            }
        }
    }

    #[Test]
    public function setup_prints_the_service_configuration_of_the_application(): void
    {
        $tester = new ApplicationTester($this->createApplication());

        $tester->run(['command' => 'messenger-auto-scale:setup', 'type' => 'systemd', '--user' => 'www-data']);

        self::assertSame(0, $tester->getStatusCode());
        $unit = $tester->getDisplay();
        self::assertStringContainsString("\nUser=www-data\n", $unit);
        self::assertStringContainsString('messenger-auto-scale:consume --no-interaction', $unit);
        self::assertStringContainsString("\nEnvironment=APP_ENV=test\n", $unit);
        // The pools of the fixture have no stop_deadline: they wait indefinitely.
        self::assertStringContainsString("\nTimeoutStopSec=infinity\n", $unit);
    }

    #[Test]
    public function shutdown_requests_the_supervisors_to_stop(): void
    {
        $tester = new ApplicationTester($this->createApplication());
        $since = microtime(true) - 1;

        $tester->run(['command' => 'messenger-auto-scale:shutdown']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Shutdown requested to all the supervisors.', $tester->getDisplay());
        self::assertTrue($this->getSupervisorControl()->isShutdownRequested('any-host', $since));
    }

    #[Test]
    public function shutdown_can_target_the_supervisors_of_a_host(): void
    {
        $tester = new ApplicationTester($this->createApplication());
        $since = microtime(true) - 1;

        $tester->run(['command' => 'messenger-auto-scale:shutdown', '--host' => 'web-1']);

        self::assertStringContainsString('Shutdown requested to the supervisors of the host "web-1".', $tester->getDisplay());
        self::assertTrue($this->getSupervisorControl()->isShutdownRequested('web-1', $since));
        self::assertFalse($this->getSupervisorControl()->isShutdownRequested('web-2', $since));
    }

    #[Test]
    public function drain_status_tells_whether_a_worker_is_handling_a_message(): void
    {
        $tester = new ApplicationTester($this->createApplication());

        $tester->run(['command' => 'messenger-auto-scale:drain-status', '--json' => true]);
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['safe_to_stop' => true, 'busy_workers' => 0, 'busy_pids' => [], 'error' => null], json_decode($tester->getDisplay(), true));

        // The current process plays a worker handling a message.
        $this->getService(BusyWorkerManager::class)->markBusy();
        try {
            $tester->run(['command' => 'messenger-auto-scale:drain-status', '--json' => true]);
        } finally {
            $this->getService(BusyWorkerManager::class)->markIdle();
        }
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame(['safe_to_stop' => false, 'busy_workers' => 1, 'busy_pids' => [(int) getmypid()], 'error' => null], json_decode($tester->getDisplay(), true));

        $tester->run(['command' => 'messenger-auto-scale:drain-status']);
        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Safe to stop: no worker is handling a message.', $tester->getDisplay());
    }

    private function getSupervisorControl(): SupervisorControl
    {
        return $this->getService(SupervisorControl::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function getService(string $id): object
    {
        $service = $this->bootedKernel()->getContainer()->get($id);
        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('The service "%s" is missing.', $id));
        }

        return $service;
    }

    private function bootedKernel(): TestKernel
    {
        return $this->kernel ?? throw new \LogicException('The application must be created first.');
    }

    private function createApplication(): Application
    {
        $this->kernel = new TestKernel([
            __DIR__.'/../Fixtures/messenger-config-with-priority.yaml',
            __DIR__.'/../Fixtures/auto-scale-config-for-commands.yaml',
        ]);
        $application = new Application($this->kernel);
        $application->setAutoExit(false);

        return $application;
    }
}
