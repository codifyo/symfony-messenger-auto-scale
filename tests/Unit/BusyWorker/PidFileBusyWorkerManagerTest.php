<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\BusyWorker;

use Codifyo\SymfonyMessengerAutoScale\BusyWorker\PidFileBusyWorkerManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PidFileBusyWorkerManagerTest extends TestCase
{
    /** A pid that does not exist (above the Linux maximum). */
    private const DEAD_PID = 9999999;

    private string $directory;
    private PidFileBusyWorkerManager $manager;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/codifyo-messenger-auto-scale-tests/busy-'.bin2hex(random_bytes(6));
        $this->manager = new PidFileBusyWorkerManager($this->directory, 'busy-');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);
    }

    #[Test]
    public function marks_the_current_process_busy_then_idle(): void
    {
        $pid = (int) getmypid();
        $this->assertFalse($this->manager->isProcessBusy($pid));
        $this->assertSame([], $this->manager->busyPids());

        $this->manager->markBusy();
        $this->assertTrue($this->manager->isProcessBusy($pid));
        $this->assertSame([$pid], $this->manager->busyPids());
        $this->assertFileExists($this->directory.'/busy-'.$pid);

        $this->manager->markIdle();
        $this->assertFalse($this->manager->isProcessBusy($pid));
        $this->assertSame([], $this->manager->busyPids());
    }

    #[Test]
    public function ignores_and_cleans_up_the_markers_of_processes_that_are_gone(): void
    {
        if (!\function_exists('posix_kill') && !is_dir('/proc/self')) {
            $this->markTestSkipped('Detecting dead processes needs ext-posix or /proc.');
        }

        mkdir($this->directory, 0777, true);
        touch($this->directory.'/busy-'.self::DEAD_PID);
        $this->manager->markBusy();

        $this->assertFalse($this->manager->isProcessBusy(self::DEAD_PID));
        $this->assertSame([(int) getmypid()], $this->manager->busyPids());

        $this->manager->cleanup();
        $this->assertFileDoesNotExist($this->directory.'/busy-'.self::DEAD_PID);
        $this->assertFileDoesNotExist($this->directory.'/busy-'.getmypid(), 'A starting worker removes its own stale marker.');
    }

    #[Test]
    public function only_reads_the_files_with_its_prefix(): void
    {
        mkdir($this->directory, 0777, true);
        touch($this->directory.'/other-'.getmypid());
        touch($this->directory.'/busy-not-a-pid');

        $this->assertSame([], $this->manager->busyPids());
    }
}
