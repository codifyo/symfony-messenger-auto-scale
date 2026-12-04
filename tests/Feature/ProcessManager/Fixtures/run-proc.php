<?php

declare(strict_types=1);

// Fake worker: logs its pid every second into the file given as first argument, stops on SIGTERM/SIGINT.
$arguments = $_SERVER['argv'] ?? null;
$logPath = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : throw new InvalidArgumentException('Usage: run-proc.php <log-path>');

// Without ext-pcntl (e.g. Windows), the default handlers stop the process.
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);

    foreach ([\SIGTERM, \SIGINT] as $signal) {
        pcntl_signal($signal, static function (): void { exit; });
    }
}

// just in case we get a rogue proc, just stop after 10 iterations
foreach (range(1, 10) as $i) {
    file_put_contents($logPath, 'log: '.getmypid()."\n", \FILE_APPEND | \LOCK_EX);
    sleep(1);
}
