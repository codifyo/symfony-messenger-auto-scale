<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\DependencyInjection;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Validates the "scalers" chains of the pools when the container is compiled, and resolves their options.
 *
 * @internal
 */
final class ScalersConfigResolver
{
    /** Pool keys configuring the default chain; they cannot be combined with "scalers". */
    private const LEGACY_KEYS = ['min_procs', 'max_procs', 'message_rate', 'scale_up_threshold_seconds', 'scale_down_threshold_seconds'];

    /** @param array<string, class-string<AutoScalerFactory>> $factoryClassesByType */
    public function __construct(private readonly array $factoryClassesByType)
    {
    }

    /** Finds the scaler factories: the services tagged messenger_auto_scale.scaler_factory. */
    public static function fromContainer(ContainerBuilder $container): self
    {
        $factoryClassesByType = [];
        foreach ($container->findTaggedServiceIds(AutoScalerFactory::TAG) as $serviceId => $tags) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($serviceId)->getClass() ?? $serviceId);
            if (!\is_string($class) || !is_subclass_of($class, AutoScalerFactory::class)) {
                throw new \LogicException(\sprintf('The scaler factory service "%s" must implement "%s".', $serviceId, AutoScalerFactory::class));
            }

            $type = $class::getType();
            if (isset($factoryClassesByType[$type]) && $factoryClassesByType[$type] !== $class) {
                throw new \LogicException(\sprintf('The scaler type "%s" is defined by two factories: "%s" and "%s".', $type, $factoryClassesByType[$type], $class));
            }
            $factoryClassesByType[$type] = $class;
        }

        return new self($factoryClassesByType);
    }

    /**
     * Validates the scalers chain of a pool and returns the pool with resolved options.
     *
     * @param array<string, mixed> $rawPool
     *
     * @return array<string, mixed>
     */
    public function resolvePool(string $poolName, array $rawPool): array
    {
        $scalers = $rawPool['scalers'] ?? [];
        if (!\is_array($scalers) || [] === $scalers) {
            return $rawPool;
        }

        $legacyKeys = array_values(array_intersect(self::LEGACY_KEYS, array_keys($rawPool)));
        if ([] !== $legacyKeys) {
            throw new \LogicException(\sprintf('The pool "%s" configures both "scalers" and "%s": move these options to the scalers (e.g. {type: min-max, min_procs: …}, {type: queue-size, message_rate: …}, {type: debounce, scale_up_threshold_seconds: …}).', $poolName, implode('", "', $legacyKeys)));
        }

        $resolvedScalers = [];
        $lastIndex = \count($scalers) - 1;
        foreach (array_values($scalers) as $index => $scaler) {
            $resolvedScalers[] = $this->resolveScaler($poolName, \is_array($scaler) ? $scaler : [], $index === $lastIndex);
        }
        $rawPool['scalers'] = $resolvedScalers;

        return $rawPool;
    }

    /**
     * @param array<mixed> $scaler
     *
     * @return array<string, mixed>
     */
    private function resolveScaler(string $poolName, array $scaler, bool $isLast): array
    {
        $type = \is_string($scaler['type'] ?? null) ? $scaler['type'] : '';
        $factoryClass = $this->factoryClassesByType[$type] ?? null;
        if (null === $factoryClass) {
            throw new \LogicException(\sprintf('The pool "%s" uses the unknown scaler type "%s". Available types: %s.', $poolName, $type, implode(', ', array_keys($this->factoryClassesByType))));
        }

        if ($isLast && $factoryClass::isWrapping()) {
            throw new \LogicException(\sprintf('The last scaler of the pool "%s" must compute the number of workers (one of: %s): "%s" only adjusts the result of the next scaler.', $poolName, implode(', ', $this->baseTypes()), $type));
        }
        if (!$isLast && !$factoryClass::isWrapping()) {
            throw new \LogicException(\sprintf('The scaler "%s" of the pool "%s" computes the number of workers on its own: it must be the last scaler of the chain.', $type, $poolName));
        }

        $options = $scaler;
        unset($options['type']);
        $stringKeyedOptions = [];
        foreach ($options as $name => $value) {
            $stringKeyedOptions[(string) $name] = $value;
        }

        try {
            $resolvedOptions = $factoryClass::resolveOptions($stringKeyedOptions);
        } catch (\InvalidArgumentException $exception) {
            throw new \LogicException(\sprintf('Invalid options for the scaler "%s" of the pool "%s": %s', $type, $poolName, $exception->getMessage()), 0, $exception);
        }

        return ['type' => $type] + $resolvedOptions;
    }

    /** @return list<string> */
    private function baseTypes(): array
    {
        return array_keys(array_filter($this->factoryClassesByType, static fn (string $class): bool => !$class::isWrapping()));
    }
}
