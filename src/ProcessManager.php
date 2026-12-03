<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

/**
 * Starts and stops the worker processes of a pool.
 *
 * @template TProcess of mixed
 */
interface ProcessManager
{
    /** @return TProcess a process reference */
    public function createProcess(): mixed;

    /** @param TProcess $processRef */
    public function killProcess(mixed $processRef): void;

    /** @param TProcess $processRef */
    public function isProcessRunning(mixed $processRef): bool;

    /** @param TProcess $processRef */
    public function getPid(mixed $processRef): ?int;
}
