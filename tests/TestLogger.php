<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests;

use Psr\Log\AbstractLogger;

/** Records the log entries in memory (replaces Psr\Log\Test\TestLogger, removed in psr/log 3). */
final class TestLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param string|\Stringable $message
     * @param array<mixed>       $context
     */
    public function log($level, $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
