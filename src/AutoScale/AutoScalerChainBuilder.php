<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Psr\Container\ContainerInterface;

/**
 * Builds the scaler of a pool from its "scalers" chain (validated and resolved when the container was compiled):
 * the last scaler is the base one, each previous scaler wraps the next.
 */
final class AutoScalerChainBuilder
{
    /** @param ContainerInterface $factoriesByType the scaler factories, by type */
    public function __construct(private readonly ContainerInterface $factoriesByType)
    {
    }

    /** @param list<array<string, mixed>> $scalers each scaler: its "type" and its resolved options */
    public function build(array $scalers): AutoScale
    {
        $autoScale = null;
        foreach (array_reverse($scalers) as $scaler) {
            $type = \is_string($scaler['type'] ?? null) ? $scaler['type'] : '';
            $options = $scaler;
            unset($options['type']);

            $autoScale = $this->getFactory($type)->create($options, $autoScale);
        }

        if (null === $autoScale) {
            throw new \LogicException('A scalers chain needs at least one scaler.');
        }

        return $autoScale;
    }

    private function getFactory(string $type): AutoScalerFactory
    {
        $factory = $this->factoriesByType->has($type) ? $this->factoriesByType->get($type) : null;
        if (!$factory instanceof AutoScalerFactory) {
            throw new \LogicException(\sprintf('There is no scaler factory for the type "%s".', $type));
        }

        return $factory;
    }
}
