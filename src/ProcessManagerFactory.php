<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

interface ProcessManagerFactory
{
    /** @return ProcessManager<mixed> */
    public function createFromSupervisorPoolConfig(SupervisorPoolConfig $config): ProcessManager;
}
