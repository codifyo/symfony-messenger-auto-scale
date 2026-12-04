<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/**
 * Option resolution for scalers whose options are all non-negative integers (null meaning "not set").
 *
 * @internal
 */
trait IntOptionsTrait
{
    /**
     * @param array<string, mixed>    $options
     * @param array<string, int|null> $defaults
     *
     * @return array<string, int|null>
     */
    private static function resolveIntOptions(array $options, array $defaults): array
    {
        $unknownOptions = array_diff(array_keys($options), array_keys($defaults));
        if ([] !== $unknownOptions) {
            throw new \InvalidArgumentException(\sprintf('Unknown option(s) "%s", the available options are "%s".', implode('", "', $unknownOptions), implode('", "', array_keys($defaults))));
        }

        $resolved = [];
        foreach ($defaults as $name => $default) {
            $value = $options[$name] ?? $default;
            if (null !== $value && (!\is_int($value) || $value < 0)) {
                throw new \InvalidArgumentException(\sprintf('The option "%s" must be a non-negative integer, %s given.', $name, get_debug_type($value)));
            }
            $resolved[$name] = $value;
        }

        return $resolved;
    }

    /** @param array<string, mixed> $options */
    private static function intOrNull(array $options, string $name): ?int
    {
        $value = $options[$name] ?? null;

        return \is_int($value) ? $value : null;
    }

    private static function requireInner(?AutoScale $inner): AutoScale
    {
        if (null === $inner) {
            throw new \LogicException(\sprintf('The "%s" scaler wraps another scaler: it cannot be the last of a chain.', static::getType()));
        }

        return $inner;
    }
}
