<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AggregatingReceiverMessageCount;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle\InitsKernel;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\CatalogMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\HandledMessageLog;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\SalesMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\RequiresSupervisorPoolConfigs;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Process\Process;

final class BundleTest extends TestCase
{
    use InitsKernel;

    private RequiresSupervisorPoolConfigs $requiresPoolConfigs;
    private ?Process $proc = null;

    protected function tearDown(): void
    {
        if ($this->proc) {
            $this->proc->stop();
        }
    }

    #[Test]
    public function supervisor_pool_config_is_built_from_sf_configuration(): void
    {
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfig());
        $this->when_the_requires_supervisor_pool_configs_is_created();
        $this->then_the_supervisor_pool_configs_match([
            'sales' => ['sales', 'sales_order'],
            'default' => ['catalog'],
        ]);
    }

    #[Test]
    public function supervisor_pool_config_receiver_ids_are_sorted_off_of_transport_priority_option(): void
    {
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfigWithPriority());
        $this->when_the_requires_supervisor_pool_configs_is_created();
        $this->then_the_supervisor_pool_configs_match([
            'catalog' => ['catalog_highest', 'catalog_high', 'catalog', 'catalog_low'],
        ]);
    }

    #[Test]
    public function receiver_to_pool_mapping_is_built_from_auto_scale_config(): void
    {
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfig());
        $this->when_the_requires_supervisor_pool_configs_is_created();
        $this->then_the_receiver_to_pools_mapping_matches([
            'catalog' => 'default',
            'sales' => 'sales',
            'sales_order' => 'sales',
        ]);
    }

    #[Test]
    public function consuming_messages_with_a_running_supervisor(): void
    {
        $this->given_the_message_info_file_is_reset();
        $this->given_redis_is_empty();
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfig());
        $this->given_the_supervisor_is_started();
        $this->when_the_messages_are_dispatched();
        $this->then_the_message_info_file_matches_the_messages_sent();
    }

    #[Test]
    public function stopping_the_supervisor_stops_its_workers(): void
    {
        if (!is_dir('/proc/self')) {
            $this->markTestSkipped('Lists the worker processes through /proc (Linux).');
        }

        $this->given_the_message_info_file_is_reset();
        $this->given_redis_is_empty();
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfig());
        $this->given_the_supervisor_is_started();
        $this->when_the_messages_are_dispatched();
        $this->assertNotSame([], $this->findWorkerPids(), 'The supervisor should have started workers.');

        $this->when_the_supervisor_receives_sigterm();

        $this->assertTrue(
            $this->waitUntil(fn (): bool => [] === $this->findWorkerPids()),
            'Workers are still running after the supervisor stopped: '.implode(', ', $this->findWorkerPids()).$this->supervisorOutput()
        );
    }

    #[Test]
    public function the_shutdown_command_stops_the_supervisor_and_its_workers(): void
    {
        if (!is_dir('/proc/self')) {
            $this->markTestSkipped('Lists the worker processes through /proc (Linux).');
        }

        $this->given_the_message_info_file_is_reset();
        $this->given_redis_is_empty();
        $this->given_the_kernel_is_booted_with_config($this->messengerAndAutoScaleConfig());
        $this->given_the_supervisor_is_started();
        $this->when_the_messages_are_dispatched();
        $this->assertNotSame([], $this->findWorkerPids(), 'The supervisor should have started workers.');

        // The command runs in another process than the supervisor: they share the cache (Redis).
        $shutdown = new Process([\PHP_BINARY, __DIR__.'/Fixtures/console', 'messenger-auto-scale:shutdown']);
        $shutdown->mustRun();

        $supervisor = $this->supervisorProcess();
        $this->assertTrue(
            $this->waitUntil(fn (): bool => !$supervisor->isRunning() && [] === $this->findWorkerPids()),
            'The supervisor did not stop after the shutdown command.'.$this->supervisorOutput()
        );
        $this->assertSame(0, $supervisor->getExitCode(), $this->supervisorOutput());
    }

    private function supervisorProcess(): Process
    {
        return $this->proc ?? throw new \LogicException('The supervisor must be started first.');
    }

    private function when_the_supervisor_receives_sigterm(): void
    {
        // Process::stop() sends SIGTERM, then SIGKILL if the process is still running after the timeout.
        $startedAt = microtime(true);
        $this->proc?->stop(30);
        $this->assertFalse($this->proc?->isRunning() ?? false);
        $this->assertLessThan(15, microtime(true) - $startedAt, 'The supervisor took too long to stop.'.$this->supervisorOutput());
    }

    private function supervisorOutput(): string
    {
        if (!$this->proc) {
            return '';
        }
        $lines = \array_slice(explode('
', trim($this->proc->getOutput().$this->proc->getErrorOutput())), -40);

        return '
Supervisor output (exit code '.var_export($this->proc->getExitCode(), true).'):
'.implode('
', $lines);
    }

    /** @return list<int> pids of the messenger:consume processes started by the fixture console */
    private function findWorkerPids(): array
    {
        $console = realpath(__DIR__.'/Fixtures/console');
        $pids = [];
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $cmdlineFile) {
            // Workers are started as: <php binary> <console> messenger:consume <receivers...>
            $arguments = explode("\0", (string) @file_get_contents($cmdlineFile));
            if (realpath($arguments[1] ?? '') === $console && 'messenger:consume' === ($arguments[2] ?? null)) {
                $pids[] = (int) basename(\dirname($cmdlineFile));
            }
        }

        return $pids;
    }

    public function alerts_system(): void
    {
        // setup a queue that's overflowing
        // run the queue command
    }

    private function given_the_message_info_file_is_reset(): void
    {
        HandledMessageLog::reset();
    }

    /** Messages left by a previous run would be consumed again and break the assertions. */
    private function given_redis_is_empty(): void
    {
        $redis = new \Redis();
        $redis->connect(getenv('REDIS_HOST') ?: 'localhost');
        $redis->flushAll();
    }

    /** @param list<string> $configFiles */
    private function given_the_kernel_is_booted_with_config(array $configFiles): void
    {
        $this->given_the_kernel_is_booted_with_config_resources($configFiles);
    }

    /** @return list<string> */
    private function messengerAndAutoScaleConfig(): array
    {
        return [
            __DIR__.'/Fixtures/messenger-config.yaml',
            __DIR__.'/Fixtures/auto-scale-config.yaml',
        ];
    }

    /** @return list<string> */
    private function messengerAndAutoScaleConfigWithPriority(): array
    {
        return [
            __DIR__.'/Fixtures/messenger-config-with-priority.yaml',
            __DIR__.'/Fixtures/auto-scale-config-with-priority.yaml',
        ];
    }

    private function given_the_supervisor_is_started(): void
    {
        // Verbose output (logs of the supervisor on stderr) to explain a failure.
        $this->proc = new Process([\PHP_BINARY, __DIR__.'/Fixtures/console', 'messenger-auto-scale:consume'], null, ['SHELL_VERBOSITY' => '3']);
        $this->proc
            ->setTimeout(null)
            ->start();
    }

    private function waitUntil(callable $fn, int $usleepDuration = 10000): bool
    {
        $i = 0;
        while ($i < 1000) {
            if ($fn()) {
                return true;
            }
            usleep($usleepDuration);
            ++$i;
        }

        return false;
    }

    private function when_the_requires_supervisor_pool_configs_is_created(): void
    {
        $this->requiresPoolConfigs = $this->requiresSupervisorPoolConfigs();
    }

    private function when_the_messages_are_dispatched(): void
    {
        $bus = $this->getService(MessageBusInterface::class, MessageBusInterface::class);
        $bus->dispatch(new CatalogMessage(1));
        $bus->dispatch(new SalesMessage(2));

        foreach ($this->getMessageCountPools() as $getMessageCount) {
            $res = $this->waitUntil(static fn (): bool => 0 === $getMessageCount->getMessageCount());

            if (!$res) {
                throw new \RuntimeException('Messages never consumed...');
            }
        }
    }

    /** @param array<string, list<string>> $expectedPoolNameToReceiverIds */
    private function then_the_supervisor_pool_configs_match(array $expectedPoolNameToReceiverIds): void
    {
        $poolNameToReceiverIds = [];
        foreach ($this->requiresPoolConfigs->poolConfigs as $poolConfig) {
            $poolNameToReceiverIds[$poolConfig->name()] = $poolConfig->receiverIds();
        }
        $this->assertEquals($expectedPoolNameToReceiverIds, $poolNameToReceiverIds);
    }

    /** @return iterable<string, AggregatingReceiverMessageCount> message counts by pool name */
    private function getMessageCountPools(): iterable
    {
        foreach ($this->requiresSupervisorPoolConfigs()->poolConfigs as $poolConfig) {
            yield $poolConfig->name() => AggregatingReceiverMessageCount::createFromReceiverIds(
                $poolConfig->receiverIds(),
                $this->getService('messenger.receiver_locator', ContainerInterface::class)
            );
        }
    }

    /** @param array<string, string> $mapping */
    private function then_the_receiver_to_pools_mapping_matches(array $mapping): void
    {
        $this->assertEquals($mapping, $this->requiresPoolConfigs->receiverToPoolMapping);
    }

    private function requiresSupervisorPoolConfigs(): RequiresSupervisorPoolConfigs
    {
        return $this->getService(RequiresSupervisorPoolConfigs::class, RequiresSupervisorPoolConfigs::class);
    }

    private function then_the_message_info_file_matches_the_messages_sent(): void
    {
        // An empty queue only means the messages were fetched by the workers: wait for the handlers to finish.
        $this->waitUntil(static fn (): bool => \count(HandledMessageLog::read()) >= 5);
        $res = HandledMessageLog::read();
        sort($res);
        $this->assertEquals([
            'catalog: 1',
            'sales-order: 2',
            'sales-order: 2',
            'sales: 2',
            'sales: 2',
        ], $res);
    }
}
