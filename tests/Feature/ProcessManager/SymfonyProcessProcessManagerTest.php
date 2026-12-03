<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManagerTestOutline;

final class SymfonyProcessProcessManagerTest extends ProcessManagerTestOutline
{
    public function createProcessManager(): ProcessManager {
        return new ProcessManager\SymfonyProcessProcessManager(['php', __DIR__ . '/Fixtures/run-proc.php', self::logPath()]);
    }
}
