<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager\SymfonyProcessProcessManager;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManagerTestOutline;

final class SymfonyProcessProcessManagerTest extends ProcessManagerTestOutline
{
    public function createProcessManager(): SymfonyProcessProcessManager
    {
        return new SymfonyProcessProcessManager(['php', __DIR__.'/Fixtures/run-proc.php', self::logPath()]);
    }
}
