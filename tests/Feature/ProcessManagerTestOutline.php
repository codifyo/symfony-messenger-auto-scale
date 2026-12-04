<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\ProcessManager;
use PHPUnit\Framework\TestCase;

abstract class ProcessManagerTestOutline extends TestCase
{
    /** @return ProcessManager<mixed> */
    abstract public function createProcessManager(): ProcessManager;

    /** Outside of the project: concurrent appends to a Docker bind mount (Windows/macOS) are not atomic. */
    protected static function logPath(): string
    {
        return sys_get_temp_dir().'/codifyo-messenger-auto-scale-tests/run-proc.log';
    }

    public static function setUpBeforeClass(): void
    {
        @mkdir(\dirname(self::logPath()), 0777, true);
        @unlink(self::logPath());
    }

    public static function tearDownAfterClass(): void
    {
        @unlink(self::logPath());
    }

    public function test_can_manage_procs(): void
    {
        $procManager = $this->createProcessManager();

        $proc1 = $procManager->createProcess();
        $proc2 = $procManager->createProcess();

        $this->assertTrue($procManager->isProcessRunning($proc1));
        $this->assertTrue($procManager->isProcessRunning($proc2));

        $proc1Pid = $procManager->getPid($proc1);
        $proc2Pid = $procManager->getPid($proc2);

        // Wait until both processes have started and written to the log (up to 10 seconds): a fixed delay
        // is not enough on slow file systems (e.g. Docker bind mounts on Windows/macOS).
        $this->waitUntilBothProcessesHaveLogged();

        $procManager->killProcess($proc1);
        $procManager->killProcess($proc2);
        $this->assertFalse($procManager->isProcessRunning($proc1));
        $this->assertFalse($procManager->isProcessRunning($proc2));

        $rows = $this->readLoggedRows();

        if ('\\' === \DIRECTORY_SEPARATOR) {
            // On Windows, Symfony Process runs the command through cmd.exe: getPid() is the pid of the wrapper.
            $this->assertCount(2, $rows, 'Both processes should have logged.');

            return;
        }

        // Sorted like the logged rows (as strings: "log: 100" comes before "log: 99").
        $expectedRows = ["log: $proc1Pid\n", "log: $proc2Pid\n"];
        sort($expectedRows);
        $this->assertEquals($expectedRows, $rows);
    }

    private function waitUntilBothProcessesHaveLogged(): void
    {
        $deadline = microtime(true) + 10;
        while (\count($this->readLoggedRows()) < 2 && microtime(true) < $deadline) {
            usleep(50000);
        }
    }

    /** @return list<string> */
    private function readLoggedRows(): array
    {
        $rows = array_values(array_unique(@file(self::logPath()) ?: []));
        sort($rows);

        return $rows;
    }
}
