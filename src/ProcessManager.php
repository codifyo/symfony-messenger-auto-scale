<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager\TerminationDetails;

/**
 * Starts and stops the worker processes of a pool.
 *
 * @template TProcess of mixed
 */
interface ProcessManager
{
    /** @return TProcess a process reference */
    public function createProcess(): mixed;

    /**
     * Stops the process and waits for it (SIGTERM, then SIGKILL after a few seconds).
     *
     * @param TProcess $processRef
     */
    public function killProcess(mixed $processRef): void;

    /**
     * Asks the process to stop (SIGTERM) without waiting: a messenger:consume worker finishes the message it is
     * handling, then exits. {@see isProcessRunning()} tells when it is done.
     *
     * @param TProcess $processRef
     */
    public function terminateProcess(mixed $processRef): void;

    /**
     * Kills the process immediately (SIGKILL), even in the middle of a message.
     *
     * @param TProcess $processRef
     */
    public function forceKillProcess(mixed $processRef): void;

    /** @param TProcess $processRef */
    public function isProcessRunning(mixed $processRef): bool;

    /** @param TProcess $processRef */
    public function getPid(mixed $processRef): ?int;

    /**
     * How the process ended (exit code, signal…), as far as it is known.
     *
     * @param TProcess $processRef
     */
    public function getTerminationDetails(mixed $processRef): TerminationDetails;
}
