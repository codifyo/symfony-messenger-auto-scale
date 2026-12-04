<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager\SymfonyProcessProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManagerTestOutline;
use PHPUnit\Framework\Attributes\Test;

final class SymfonyProcessProcessManagerTest extends ProcessManagerTestOutline
{
    public function createProcessManager(): SymfonyProcessProcessManager
    {
        return new SymfonyProcessProcessManager(['php', __DIR__.'/Fixtures/run-proc.php', self::logPath()]);
    }

    #[Test]
    public function starts_the_workers_with_the_php_options_and_environment_variables(): void
    {
        $output = tempnam(sys_get_temp_dir(), 'mas');
        self::assertIsString($output);
        $processManager = new SymfonyProcessProcessManager(
            [\PHP_BINARY, '-d', 'precision=7', '-r', 'file_put_contents($argv[1], getenv("APP_WORKER")."|".ini_get("precision")."|".(getenv("PATH") ? "path" : ""));', $output],
            ['APP_WORKER' => 'sales'],
        );

        try {
            $process = $processManager->createProcess();
            $process->wait();

            // The variables are added to those of the supervisor (PATH is kept).
            self::assertSame('sales|7|path', file_get_contents($output));
        } finally {
            @unlink($output);
        }
    }
}
