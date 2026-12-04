<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Codifyo\SymfonyMessengerAutoScale\ProcessManager;
use Codifyo\SymfonyMessengerAutoScale\ProcessManager\TerminationDetails;

/**
 * In-memory process manager: processes are integer ids (also used as pids).
 *
 * A process marked busy simulates a messenger worker handling a message: on SIGTERM it keeps running until its message
 * is done ({@see finishMessage()}); only a forced kill stops it earlier. It also acts as the busy worker manager.
 *
 * @implements ProcessManager<int>
 */
final class MockProcessManager implements ProcessManager, BusyWorkerManager
{
    private int $idCounter = 1;

    /** @var array<int, array{isRunning: bool, id: int, busy: bool, terminating: bool}> */
    private array $procsById = [];

    /** @var list<int> */
    private array $forceKilled = [];

    public function createProcess(): int
    {
        $procId = $this->idCounter;
        ++$this->idCounter;
        $this->procsById[$procId] = ['isRunning' => true, 'id' => $procId, 'busy' => false, 'terminating' => false];

        return $procId;
    }

    /** @param int $processRef */
    public function killProcess(mixed $processRef): void
    {
        unset($this->procsById[$processRef]);
    }

    /** @param int $processRef */
    public function terminateProcess(mixed $processRef): void
    {
        if (!isset($this->procsById[$processRef])) {
            return;
        }

        if ($this->procsById[$processRef]['busy']) {
            $this->procsById[$processRef]['terminating'] = true;

            return;
        }

        unset($this->procsById[$processRef]);
    }

    /** @param int $processRef */
    public function forceKillProcess(mixed $processRef): void
    {
        if (isset($this->procsById[$processRef])) {
            $this->forceKilled[] = $processRef;
        }
        unset($this->procsById[$processRef]);
    }

    /** @param int $processRef */
    public function isProcessRunning(mixed $processRef): bool
    {
        return $this->procsById[$processRef]['isRunning'] ?? false;
    }

    /** @param int $processRef */
    public function getPid(mixed $processRef): int
    {
        return $processRef;
    }

    /** @param int $processRef */
    public function getTerminationDetails(mixed $processRef): TerminationDetails
    {
        $isStopped = false === ($this->procsById[$processRef]['isRunning'] ?? true);

        return $isStopped ? new TerminationDetails(1) : new TerminationDetails();
    }

    /** Simulates a crash of the process. */
    public function stopProcess(int $processId): void
    {
        if (isset($this->procsById[$processId])) {
            $this->procsById[$processId]['isRunning'] = false;
        }
    }

    /** Simulates a worker starting to handle a long message. */
    public function startMessage(int $processId): void
    {
        if (isset($this->procsById[$processId])) {
            $this->procsById[$processId]['busy'] = true;
        }
    }

    /** Simulates a worker finishing its message: it exits if it was asked to stop. */
    public function finishMessage(int $processId): void
    {
        if (!isset($this->procsById[$processId])) {
            return;
        }

        $this->procsById[$processId]['busy'] = false;
        if ($this->procsById[$processId]['terminating']) {
            unset($this->procsById[$processId]);
        }
    }

    /** @return list<int> */
    public function getForceKilled(): array
    {
        return $this->forceKilled;
    }

    /** @return list<array{isRunning: bool, id: int, busy: bool, terminating: bool}> */
    public function getProcs(): array
    {
        return array_values($this->procsById);
    }

    // BusyWorkerManager

    public function markBusy(): void
    {
    }

    public function markIdle(): void
    {
    }

    public function isProcessBusy(int $pid): bool
    {
        return $this->procsById[$pid]['busy'] ?? false;
    }

    public function busyPids(): array
    {
        return array_values(array_map(static fn (array $proc): int => $proc['id'], array_filter($this->procsById, static fn (array $proc): bool => $proc['busy'])));
    }

    public function cleanup(): void
    {
    }
}
