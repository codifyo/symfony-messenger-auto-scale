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
}
