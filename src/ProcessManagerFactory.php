<?php

namespace Codifyo\SymfonyMessengerAutoScale;

interface ProcessManagerFactory
{
    public function createFromSupervisorPoolConfig(SupervisorPoolConfig $config): ProcessManager;
}
