<?php

// Fake worker: logs its pid every second into the file given as first argument, stops on SIGTERM/SIGINT.
$logPath = $argv[1];

pcntl_async_signals(true);

foreach ([SIGTERM, SIGINT] as $signal) {
    pcntl_signal($signal, function() { exit; });
}

// just in case we get a rogue proc, just stop after 10 iterations
foreach (range(1, 10) as $i) {
    file_put_contents($logPath, 'log: ' . getmypid() . "\n", FILE_APPEND | LOCK_EX);
    sleep(1);
}
