<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

/**
 * Log of the messages handled by the workers spawned during the tests.
 *
 * Several workers append to it concurrently: it lives in the system temp directory (appends to a Docker bind
 * mount on Windows/macOS are not atomic) and every write takes an exclusive lock.
 */
final class HandledMessageLog
{
    public static function path(): string
    {
        return sys_get_temp_dir().'/codifyo-messenger-auto-scale-tests/handled-messages.log';
    }

    public static function append(string $line): void
    {
        $path = self::path();
        if (!is_dir(\dirname($path))) {
            @mkdir(\dirname($path), 0777, true);
        }
        file_put_contents($path, $line."\n", \FILE_APPEND | \LOCK_EX);
    }

    /** @return list<string> */
    public static function read(): array
    {
        return array_map(trim(...), @file(self::path()) ?: []);
    }

    public static function reset(): void
    {
        @unlink(self::path());
    }
}
