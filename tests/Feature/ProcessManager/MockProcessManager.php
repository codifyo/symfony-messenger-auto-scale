<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ProcessManager;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager;
use Codifyo\SymfonyMessengerAutoScale\ProcessManager\TerminationDetails;

/**
 * In-memory process manager: processes are integer ids.
 *
 * @implements ProcessManager<int>
 */
final class MockProcessManager implements ProcessManager
{
    private int $idCounter = 1;

    /** @var array<int, array{isRunning: bool, id: int}> */
    private array $procsById = [];

    public function createProcess(): int
    {
        $procId = $this->idCounter;
        ++$this->idCounter;
        $this->procsById[$procId] = ['isRunning' => true, 'id' => $procId];

        return $procId;
    }

    /** @param int $processRef */
    public function killProcess(mixed $processRef): void
    {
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

    public function stopProcess(int $processId): void
    {
        if (isset($this->procsById[$processId])) {
            $this->procsById[$processId]['isRunning'] = false;
        }
    }

    /** @return list<array{isRunning: bool, id: int}> */
    public function getProcs(): array
    {
        return array_values($this->procsById);
    }
}
