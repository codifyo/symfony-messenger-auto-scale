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
    /** @param list<string> $cmd */
    public function __construct(private readonly array $cmd)
    {
    }

    /** @return list<string> the command line of the workers */
    public function getCommandLine(): array
    {
        return $this->cmd;
    }

    public function createProcess(): Process
    {
        $proc = new Process($this->cmd);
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
    public function isProcessRunning(mixed $processRef): bool
    {
        return $processRef->isRunning();
    }

    /** @param Process $processRef */
    public function getPid(mixed $processRef): ?int
    {
        return $processRef->getPid();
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
