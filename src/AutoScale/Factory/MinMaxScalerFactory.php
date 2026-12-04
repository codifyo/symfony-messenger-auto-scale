<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\MinMaxClipAutoScale;

/**
 * "min-max" wrapping scaler: clips the number of workers to bounds.
 *
 * Options: min_procs, max_procs (default: none, i.e. no limit).
 */
final class MinMaxScalerFactory implements AutoScalerFactory
{
    use IntOptionsTrait;

    public static function getType(): string
    {
        return 'min-max';
    }

    public static function isWrapping(): bool
    {
        return true;
    }

    public static function resolveOptions(array $options): array
    {
        $options = self::resolveIntOptions($options, ['min_procs' => null, 'max_procs' => null]);
        if (null !== $options['min_procs'] && null !== $options['max_procs'] && $options['min_procs'] > $options['max_procs']) {
            throw new \InvalidArgumentException(\sprintf('The option "min_procs" (%d) must not be greater than "max_procs" (%d).', $options['min_procs'], $options['max_procs']));
        }

        return $options;
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        return new MinMaxClipAutoScale(self::requireInner($inner), self::intOrNull($options, 'min_procs'), self::intOrNull($options, 'max_procs'));
    }
}
