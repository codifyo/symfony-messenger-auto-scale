<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueUnhandledAutoScale;

/**
 * "queue-unhandled" base scaler: one worker more or less at a time, depending on the overflow of the queues.
 *
 * Options: allow_queued (fixed overflow threshold, default 0), allow_queued_per_worker (threshold per running worker,
 * used when allow_queued is 0, default 0).
 */
final class QueueUnhandledScalerFactory implements AutoScalerFactory
{
    use IntOptionsTrait;

    public static function getType(): string
    {
        return 'queue-unhandled';
    }

    public static function isWrapping(): bool
    {
        return false;
    }

    public static function resolveOptions(array $options): array
    {
        return self::resolveIntOptions($options, ['allow_queued' => 0, 'allow_queued_per_worker' => 0]);
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        return new QueueUnhandledAutoScale(
            self::intOrNull($options, 'allow_queued') ?? 0,
            self::intOrNull($options, 'allow_queued_per_worker') ?? 0,
        );
    }
}
