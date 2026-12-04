<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;

/**
 * "queue-size" base scaler: one worker per message_rate messages in the queues.
 *
 * Options: message_rate (messages per worker, default: the message_rate of the pool, 100).
 */
final class QueueSizeScalerFactory implements AutoScalerFactory
{
    use IntOptionsTrait;

    public static function getType(): string
    {
        return 'queue-size';
    }

    public static function isWrapping(): bool
    {
        return false;
    }

    public static function resolveOptions(array $options): array
    {
        $options = self::resolveIntOptions($options, ['message_rate' => null]);
        if (0 === $options['message_rate']) {
            throw new \InvalidArgumentException('The option "message_rate" must be greater than 0.');
        }

        return $options;
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        return new QueueSizeMessageRateAutoScale(self::intOrNull($options, 'message_rate'));
    }
}
