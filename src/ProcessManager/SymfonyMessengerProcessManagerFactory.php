<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManagerFactory;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;

/**
 * Create symfony process process manager with the symfony messenger:consume defaults.
 */
final class SymfonyMessengerProcessManagerFactory implements ProcessManagerFactory
{
    /** @param list<string> $defaultOpts */
    public function __construct(
        private readonly string $pathToConsole,
        private readonly string $command = 'messenger:consume',
        private readonly array $defaultOpts = [],
    ) {
    }

    public function createFromSupervisorPoolConfig(SupervisorPoolConfig $config): SymfonyProcessProcessManager
    {
        $command = $config->poolConfig()->workerCommand() ?? $this->command;
        $options = $config->poolConfig()->workerCommandOptions() ?? $this->defaultOpts;

        // Run the console with the PHP binary of the supervisor: works on Windows and without the executable bit.
        return new SymfonyProcessProcessManager(
            [\PHP_BINARY, ...$config->poolConfig()->phpOptions(), $this->pathToConsole, $command, ...$options, ...$config->receiverIds()],
            $config->poolConfig()->env(),
        );
    }
}
