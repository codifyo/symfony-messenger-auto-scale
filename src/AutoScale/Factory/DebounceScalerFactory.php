<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;

/**
 * "debounce" wrapping scaler: applies a scale up/down only once it has been needed for a threshold duration.
 *
 * Options: scale_up_threshold_seconds (default: the value of the pool, 5), scale_down_threshold_seconds
 * (default: the value of the pool, 60).
 */
final class DebounceScalerFactory implements AutoScalerFactory
{
    use IntOptionsTrait;

    public static function getType(): string
    {
        return 'debounce';
    }

    public static function isWrapping(): bool
    {
        return true;
    }

    public static function resolveOptions(array $options): array
    {
        return self::resolveIntOptions($options, ['scale_up_threshold_seconds' => null, 'scale_down_threshold_seconds' => null]);
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        return new DebouncingAutoScale(
            self::requireInner($inner),
            self::intOrNull($options, 'scale_up_threshold_seconds'),
            self::intOrNull($options, 'scale_down_threshold_seconds'),
        );
    }
}
