<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\BusyWorker;

/**
 * Busy markers stored as files named after the pid ("<prefix><pid>") in a local directory: they describe the workers
 * of the current machine/container only.
 */
final class PidFileBusyWorkerManager implements BusyWorkerManager
{
    public function __construct(
        private readonly string $directory,
        private readonly string $filePrefix = 'messenger-busy-',
    ) {
    }

    public function markBusy(): void
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0777, true);
        }
        file_put_contents($this->path((int) getmypid()), (string) time());
    }

    public function markIdle(): void
    {
        @unlink($this->path((int) getmypid()));
    }

    public function isProcessBusy(int $pid): bool
    {
        return is_file($this->path($pid)) && self::isProcessAlive($pid);
    }

    public function busyPids(): array
    {
        $pids = [];
        foreach ($this->markedPids() as $pid) {
            if (self::isProcessAlive($pid)) {
                $pids[] = $pid;
            }
        }
        sort($pids);

        return $pids;
    }

    public function cleanup(): void
    {
        $currentPid = (int) getmypid();
        foreach ($this->markedPids() as $pid) {
            if ($pid === $currentPid || !self::isProcessAlive($pid)) {
                @unlink($this->path($pid));
            }
        }
    }

    /**
     * Whether the process exists: with ext-posix, else through /proc (Linux). Without both, the process is considered
     * alive: waiting for a stale marker is better than killing a worker in the middle of a message.
     */
    public static function isProcessAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (\function_exists('posix_kill')) {
            // Signal 0 only checks that the process exists (EPERM: it exists but belongs to another user).
            return posix_kill($pid, 0) || 1 === posix_get_last_error();
        }

        if (is_dir('/proc/self')) {
            return is_dir('/proc/'.$pid);
        }

        return true;
    }

    /** @return list<int> */
    private function markedPids(): array
    {
        $pids = [];
        foreach (glob($this->directory.'/'.$this->filePrefix.'*') ?: [] as $file) {
            $pid = substr(basename($file), \strlen($this->filePrefix));
            if (ctype_digit($pid)) {
                $pids[] = (int) $pid;
            }
        }

        return $pids;
    }

    private function path(int $pid): string
    {
        return $this->directory.'/'.$this->filePrefix.$pid;
    }
}
