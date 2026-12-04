<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\ProcessManager\SymfonyMessengerProcessManagerFactory;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SymfonyMessengerProcessManagerFactoryTest extends TestCase
{
    #[Test]
    public function runs_messenger_consume_with_the_php_binary_of_the_supervisor(): void
    {
        $processManager = (new SymfonyMessengerProcessManagerFactory('/app/bin/console'))
            ->createFromSupervisorPoolConfig(new SupervisorPoolConfig('sales', new PoolConfig(), ['sales', 'sales_order']));

        self::assertSame(
            [\PHP_BINARY, '/app/bin/console', 'messenger:consume', 'sales', 'sales_order'],
            $processManager->getCommandLine()
        );
    }

    #[Test]
    public function uses_the_worker_command_and_options_of_the_pool(): void
    {
        $poolConfig = PoolConfig::createFromOptionsArray([
            'worker_command' => 'app:consume',
            'worker_command_options' => ['--memory-limit=128M', '--time-limit=3600'],
        ]);

        $processManager = (new SymfonyMessengerProcessManagerFactory('/app/bin/console'))
            ->createFromSupervisorPoolConfig(new SupervisorPoolConfig('sales', $poolConfig, ['sales']));

        self::assertSame(
            [\PHP_BINARY, '/app/bin/console', 'app:consume', '--memory-limit=128M', '--time-limit=3600', 'sales'],
            $processManager->getCommandLine()
        );
        self::assertSame([], $processManager->getEnv());
    }

    #[Test]
    public function passes_the_php_options_and_the_environment_variables_of_the_pool(): void
    {
        $poolConfig = PoolConfig::createFromOptionsArray([
            'php_options' => ['-d', 'memory_limit=512M', '-dmax_execution_time=0'],
            'env' => ['APP_WORKER' => '1', 'RETRIES' => 3, 'DEBUG' => false],
        ]);

        $processManager = (new SymfonyMessengerProcessManagerFactory('/app/bin/console'))
            ->createFromSupervisorPoolConfig(new SupervisorPoolConfig('sales', $poolConfig, ['sales']));

        self::assertSame(
            [\PHP_BINARY, '-d', 'memory_limit=512M', '-dmax_execution_time=0', '/app/bin/console', 'messenger:consume', 'sales'],
            $processManager->getCommandLine()
        );
        self::assertSame(['APP_WORKER' => '1', 'RETRIES' => '3', 'DEBUG' => '0'], $processManager->getEnv());
    }
}
