<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\DependencyInjection;

use Codifyo\SymfonyMessengerAutoScale\Internal\Glob;
use Codifyo\SymfonyMessengerAutoScale\MessengerAutoScaleBundle;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * @phpstan-type RawPool array<string, mixed>
 * @phpstan-type BundleConfig array{must_match_all_receivers: bool, pools: array<string, RawPool>}
 * @phpstan-type PoolDefinition array{name: string, poolConfig: RawPool, receiverIds: list<string>}
 */
final class BuildSupervisorPoolConfigCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $receiverNames = $this->findReceiverNamesSortedByPriorityAndPosition($container);
        $this->registerMappedPoolConfigData($container, $receiverNames);
        $container->setParameter('messenger_auto_scale.receiver_names', $receiverNames);
    }

    /**
     * Certain help array structures need to built from the original pool config data. To make these structures shareable
     * we register them as services factories which are responsible for transforming the array of supervisor pool config
     * into the necessary structure.
     *
     * @param list<string> $receiverNames
     *
     * @see BuildSupervisorPoolConfigCompilerPass::createSupervisorPoolConfigsFromArray()
     * @see BuildSupervisorPoolConfigCompilerPass::createReceiverToPoolMappingFromArray()
     */
    private function registerMappedPoolConfigData(ContainerBuilder $container, array $receiverNames): void
    {
        $supervisorPoolConfigs = $this->buildSupervisorPoolConfigs($this->getBundleConfig($container), $receiverNames);
        $container->findDefinition('krak.messenger_auto_scale.supervisor_pool_configs')->addArgument($supervisorPoolConfigs);
        $container->findDefinition('krak.messenger_auto_scale.receiver_to_pool_mapping')->addArgument($supervisorPoolConfigs);
    }

    /** @return BundleConfig */
    private function getBundleConfig(ContainerBuilder $container): array
    {
        $config = $container->getParameter(MessengerAutoScaleBundle::CONFIG_PARAMETER);
        if (!\is_array($config) || !\is_array($config['pools'] ?? null)) {
            throw new \LogicException(\sprintf('The parameter "%s" must hold the processed bundle configuration.', MessengerAutoScaleBundle::CONFIG_PARAMETER));
        }

        /** @var BundleConfig $config */
        return $config;
    }

    /**
     * @param BundleConfig $rawPoolConfig
     * @param list<string> $receiverNames
     *
     * @return list<PoolDefinition>
     */
    private function buildSupervisorPoolConfigs(array $rawPoolConfig, array $receiverNames): array
    {
        $poolDefinitions = [];
        foreach ($rawPoolConfig['pools'] as $poolName => $rawPool) {
            if (!\count($receiverNames)) {
                throw new \LogicException('No receivers/transports are left to match pool config - '.$poolName);
            }

            [$matchedReceiverNames, $receiverNames] = $this->matchReceiverNameFromRawPool($rawPool, $receiverNames);
            $poolDefinitions[] = ['name' => $poolName, 'poolConfig' => $rawPool, 'receiverIds' => $matchedReceiverNames];
        }

        if (\count($receiverNames) && $rawPoolConfig['must_match_all_receivers']) {
            throw new \LogicException('Some receivers were not matched by the pool config: '.implode(', ', $receiverNames));
        }

        return $poolDefinitions;
    }

    /**
     * Return the matched receiver names and unmatched receiver names as a two tuple.
     *
     * @param RawPool      $rawPool
     * @param list<string> $receiverNames
     *
     * @return array{list<string>, list<string>}
     */
    private function matchReceiverNameFromRawPool(array $rawPool, array $receiverNames): array
    {
        $matched = [];
        $unmatched = [];
        $glob = new Glob(\is_string($rawPool['receivers'] ?? null) ? $rawPool['receivers'] : '');
        foreach ($receiverNames as $receiverName) {
            if ($glob->matches($receiverName)) {
                $matched[] = $receiverName;
            } else {
                $unmatched[] = $receiverName;
            }
        }

        return [$matched, $unmatched];
    }

    /**
     * Receivers are read from the services tagged "messenger.receiver" (the transports declared in the framework
     * configuration, in declaration order, plus any custom receiver), instead of re-processing the framework config.
     *
     * @return list<string>
     */
    private function findReceiverNamesSortedByPriorityAndPosition(ContainerBuilder $container): array
    {
        $receiverNamesToSort = [];
        $position = 0;
        foreach ($container->findTaggedServiceIds('messenger.receiver') as $serviceId => $tags) {
            $priority = $this->findTransportOptions($container->getDefinition($serviceId))['priority'] ?? 0;
            foreach ($tags as $tag) {
                $alias = \is_array($tag) ? ($tag['alias'] ?? null) : null;
                $receiverNamesToSort[] = [
                    'name' => \is_string($alias) ? $alias : $serviceId,
                    'priority' => is_numeric($priority) ? (int) $priority : 0,
                    'position' => $position,
                ];
                ++$position;
            }
        }
        usort(
            $receiverNamesToSort,
            // sort by priority desc, position asc
            static fn (array $a, array $b): int => ($b['priority'] <=> $a['priority']) ?: ($a['position'] <=> $b['position'])
        );

        return array_column($receiverNamesToSort, 'name');
    }

    /**
     * Transports declared in the framework configuration are built by the messenger transport factory with
     * the arguments (dsn, options, serializer).
     *
     * @return array<mixed>
     */
    private function findTransportOptions(Definition $definition): array
    {
        $options = $definition->getArguments()[1] ?? null;

        return \is_array($options) ? $options : [];
    }

    /**
     * @param list<PoolDefinition> $poolConfigs
     *
     * @return list<SupervisorPoolConfig>
     */
    public static function createSupervisorPoolConfigsFromArray(array $poolConfigs): array
    {
        return array_map(
            static fn (array $pool): SupervisorPoolConfig => new SupervisorPoolConfig($pool['name'], PoolConfig::createFromOptionsArray($pool['poolConfig']), $pool['receiverIds']),
            $poolConfigs
        );
    }

    /**
     * @param list<PoolDefinition> $poolConfigs
     *
     * @return array<string, string> receiver name => pool name
     */
    public static function createReceiverToPoolMappingFromArray(array $poolConfigs): array
    {
        $mapping = [];
        foreach ($poolConfigs as $pool) {
            foreach ($pool['receiverIds'] as $receiverId) {
                $mapping[$receiverId] = $pool['name'];
            }
        }

        return $mapping;
    }
}
