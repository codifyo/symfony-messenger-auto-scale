<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/**
 * Creates the scalers of a pool's "scalers" chain:
 *
 *     scalers:
 *       - { type: min-max, min_procs: 1, max_procs: 10 }   # outermost: applied last
 *       - { type: debounce }
 *       - { type: queue-size, message_rate: 100 }          # base scaler: computes the number of workers
 *
 * Every service implementing this interface is registered automatically (autoconfiguration). The static methods are
 * called when the container is compiled, to validate the configuration.
 */
interface AutoScalerFactory
{
    public const TAG = 'messenger_auto_scale.scaler_factory';

    /** The value of the "type" key in the configuration, e.g. "queue-size". */
    public static function getType(): string;

    /**
     * Whether the scaler wraps another scaler (e.g. min-max, debounce). The last scaler of a chain is the base
     * scaler: it must not be wrapping, and all the others must be.
     */
    public static function isWrapping(): bool;

    /**
     * Validates the options of the scaler and returns them normalized, with their default values.
     *
     * @param array<string, mixed> $options the scaler configuration without the "type" key
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException when an option is unknown or invalid
     */
    public static function resolveOptions(array $options): array;

    /**
     * @param array<string, mixed> $options resolved options
     * @param AutoScale|null       $inner   the scaler wrapped by this one, null for the base scaler
     */
    public function create(array $options, ?AutoScale $inner): AutoScale;
}
