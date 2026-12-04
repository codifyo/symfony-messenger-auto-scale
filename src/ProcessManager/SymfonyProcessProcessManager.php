<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager;
use Symfony\Component\Process\Process;

/**
 * @implements ProcessManager<Process>
 */
final class SymfonyProcessProcessManager implements ProcessManager
{
    // Numeric values: the SIG* constants only exist with ext-pcntl.
    private const SIGTERM = 15;
    private const SIGKILL = 9;

    /**
     * @param list<string>          $cmd the command line of the workers
     * @param array<string, string> $env environment variables of the workers, added to those of the supervisor
     */
    public function __construct(
        private readonly array $cmd,
        private readonly array $env = [],
    ) {
    }

    /** @return list<string> the command line of the workers */
    public function getCommandLine(): array
    {
        return $this->cmd;
    }

    /** @return array<string, string> the environment variables added to those of the supervisor */
    public function getEnv(): array
    {
        return $this->env;
    }

    public function createProcess(): Process
    {
        $proc = new Process($this->cmd, null, [] === $this->env ? null : $this->env);
        $proc->setTimeout(null)
            ->disableOutput()
            ->start();

        return $proc;
    }

    /** @param Process $processRef */
    public function killProcess(mixed $processRef): void
    {
        $processRef->stop();
    }

    /** @param Process $processRef */
    public function terminateProcess(mixed $processRef): void
    {
        $this->signal($processRef, self::SIGTERM);
    }

    /** @param Process $processRef */
    public function forceKillProcess(mixed $processRef): void
    {
        $this->signal($processRef, self::SIGKILL);
    }

    /** @param Process $processRef */
    public function isProcessRunning(mixed $processRef): bool
    {
        return $processRef->isRunning();
    }

    /** @param Process $processRef */
    public function getPid(mixed $processRef): ?int
    {
        return $processRef->getPid();
    }

    private function signal(Process $process, int $signal): void
    {
        if (!$process->isRunning()) {
            return;
        }

        try {
            $process->signal($signal);
        } catch (\Symfony\Component\Process\Exception\RuntimeException|\Symfony\Component\Process\Exception\LogicException) {
            // The process ended in the meantime.
        }
    }

    /** @param Process $processRef */
    public function getTerminationDetails(mixed $processRef): TerminationDetails
    {
        if (!$processRef->isTerminated()) {
            return new TerminationDetails();
        }

        try {
            $lifetimeSeconds = round(microtime(true) - $processRef->getStartTime(), 3);
        } catch (\LogicException) {
            $lifetimeSeconds = null;
        }

        return new TerminationDetails(
            $processRef->getExitCode(),
            $processRef->hasBeenSignaled() ? $processRef->getTermSignal() : null,
            $lifetimeSeconds,
        );
    }
}
