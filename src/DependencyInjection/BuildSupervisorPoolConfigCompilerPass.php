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
        [$receiverNames, $receiversWithPriorityOption, $failureReceiverNames] = $this->findReceiverNamesSortedByPriorityAndPosition($container);
        $config = $this->getBundleConfig($container);
        $scalersConfigResolver = ScalersConfigResolver::fromContainer($container);
        foreach ($config['pools'] as $poolName => $rawPool) {
            $config['pools'][$poolName] = $scalersConfigResolver->resolvePool((string) $poolName, $rawPool);
        }

        $supervisorPoolConfigs = $this->buildSupervisorPoolConfigs($config, $receiverNames, $receiversWithPriorityOption, $failureReceiverNames);
        $this->registerMappedPoolConfigData($container, $supervisorPoolConfigs);
        $container->setParameter('messenger_auto_scale.receiver_names', $receiverNames);
    }

    /**
     * Certain help array structures need to built from the original pool config data. To make these structures shareable
     * we register them as services factories which are responsible for transforming the array of supervisor pool config
     * into the necessary structure.
     *
     * @param list<PoolDefinition> $supervisorPoolConfigs
     *
     * @see BuildSupervisorPoolConfigCompilerPass::createSupervisorPoolConfigsFromArray()
     * @see BuildSupervisorPoolConfigCompilerPass::createReceiverToPoolMappingFromArray()
     */
    private function registerMappedPoolConfigData(ContainerBuilder $container, array $supervisorPoolConfigs): void
    {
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
     * Assigns the receivers to the pools:
     * - a list of receiver names takes exactly these receivers, in this order (the order is the consumption priority);
     *   a receiver listed by a pool is reserved for it: no other pool can list it, no glob can match it;
     * - a glob pattern takes the matching receivers not taken yet by a previous pool, sorted by the (deprecated)
     *   "priority" option of their transport, then by declaration order.
     *
     * @param BundleConfig $rawPoolConfig
     * @param list<string> $receiverNames               all the receivers, sorted by priority and position
     * @param list<string> $receiversWithPriorityOption receivers whose transport has a "priority" option
     * @param list<string> $failureReceiverNames        failure transports: only consumed when listed explicitly
     *
     * @return list<PoolDefinition>
     */
    private function buildSupervisorPoolConfigs(array $rawPoolConfig, array $receiverNames, array $receiversWithPriorityOption, array $failureReceiverNames): array
    {
        $listedReceivers = $this->findListedReceivers($rawPoolConfig['pools'], $receiverNames);

        // Receivers left for the glob patterns.
        // Failure transports hold the messages that failed: they are replayed on purpose (messenger:failed:retry), so
        // glob patterns never match them and they do not need a pool; list one explicitly to consume it.
        $remainingReceiverNames = array_values(array_diff($receiverNames, array_keys($listedReceivers), $failureReceiverNames));
        $poolDefinitions = [];
        foreach ($rawPoolConfig['pools'] as $poolName => $rawPool) {
            $poolName = (string) $poolName;
            $receivers = $rawPool['receivers'] ?? null;
            if (\is_array($receivers)) {
                $matchedReceiverNames = array_values(array_map(static fn (mixed $receiver): string => \is_scalar($receiver) ? (string) $receiver : '', $receivers));
            } else {
                if (!\count($remainingReceiverNames)) {
                    throw new \LogicException('No receivers/transports are left to match pool config - '.$poolName);
                }

                [$matchedReceiverNames, $remainingReceiverNames] = $this->matchGlob(\is_string($receivers) ? $receivers : '', $remainingReceiverNames);
                $this->deprecateTransportPriorityOption($poolName, array_values(array_intersect($matchedReceiverNames, $receiversWithPriorityOption)));
            }

            if ([] === $matchedReceiverNames) {
                throw new \LogicException(\sprintf('The receivers "%s" of the pool "%s" do not match any receiver. Available receivers: %s.', \is_string($receivers) ? $receivers : '', $poolName, implode(', ', $remainingReceiverNames)));
            }

            $poolDefinitions[] = ['name' => $poolName, 'poolConfig' => $rawPool, 'receiverIds' => $matchedReceiverNames];
        }

        if (\count($remainingReceiverNames) && $rawPoolConfig['must_match_all_receivers']) {
            throw new \LogicException('Some receivers were not matched by the pool config: '.implode(', ', $remainingReceiverNames));
        }

        return $poolDefinitions;
    }

    /**
     * Validates the receivers listed explicitly by the pools.
     *
     * @param array<string, RawPool> $pools
     * @param list<string>           $receiverNames
     *
     * @return array<string, string> listed receiver => pool name
     */
    private function findListedReceivers(array $pools, array $receiverNames): array
    {
        $listedReceivers = [];
        foreach ($pools as $poolName => $rawPool) {
            $receivers = $rawPool['receivers'] ?? null;
            if (!\is_array($receivers)) {
                continue;
            }

            foreach ($receivers as $receiver) {
                $receiver = \is_scalar($receiver) ? (string) $receiver : '';
                if (!\in_array($receiver, $receiverNames, true)) {
                    throw new \LogicException(\sprintf('The pool "%s" lists the unknown receiver "%s". Available receivers: %s.', $poolName, $receiver, implode(', ', $receiverNames)));
                }
                if (isset($listedReceivers[$receiver])) {
                    throw new \LogicException(\sprintf('The receiver "%s" is listed by several pools ("%s" and "%s"): a receiver can only be consumed by one pool.', $receiver, $listedReceivers[$receiver], $poolName));
                }
                $listedReceivers[$receiver] = (string) $poolName;
            }
        }

        return $listedReceivers;
    }

    /**
     * Return the matched receiver names and unmatched receiver names as a two tuple.
     *
     * @param list<string> $receiverNames
     *
     * @return array{list<string>, list<string>}
     */
    private function matchGlob(string $pattern, array $receiverNames): array
    {
        $matched = [];
        $unmatched = [];
        $glob = new Glob($pattern);
        foreach ($receiverNames as $receiverName) {
            if ($glob->matches($receiverName)) {
                $matched[] = $receiverName;
            } else {
                $unmatched[] = $receiverName;
            }
        }

        return [$matched, $unmatched];
    }

    /** @param list<string> $receiverNames receivers of the pool whose transport has a "priority" option */
    private function deprecateTransportPriorityOption(string $poolName, array $receiverNames): void
    {
        if ([] === $receiverNames) {
            return;
        }

        trigger_deprecation(
            'codifyo/symfony-messenger-auto-scale',
            '1.0',
            'Ordering the receivers of the pool "%s" with the "priority" option of their transport (%s) is deprecated: list the receivers of the pool in priority order instead, e.g. receivers: [%s]. The official Messenger transports (Redis, AMQP, Doctrine) reject this option.',
            $poolName,
            implode(', ', $receiverNames),
            implode(', ', $receiverNames),
        );
    }

    /**
     * Receivers are read from the services tagged "messenger.receiver" (the transports declared in the framework
     * configuration, in declaration order, plus any custom receiver), instead of re-processing the framework config.
     *
     * @return array{list<string>, list<string>, list<string>} the receiver names sorted by priority and position, the
     *                                                         receivers whose transport has a "priority" option and
     *                                                         the failure transports
     */
    private function findReceiverNamesSortedByPriorityAndPosition(ContainerBuilder $container): array
    {
        $receiverNamesToSort = [];
        $receiversWithPriorityOption = [];
        $failureReceiverNames = [];
        $position = 0;
        foreach ($container->findTaggedServiceIds('messenger.receiver') as $serviceId => $tags) {
            $options = $this->findTransportOptions($container->getDefinition($serviceId));
            $priority = $options['priority'] ?? 0;
            foreach ($tags as $tag) {
                $alias = \is_array($tag) ? ($tag['alias'] ?? null) : null;
                $name = \is_string($alias) ? $alias : $serviceId;
                $receiverNamesToSort[] = [
                    'name' => $name,
                    'priority' => is_numeric($priority) ? (int) $priority : 0,
                    'position' => $position,
                ];
                if (\array_key_exists('priority', $options)) {
                    $receiversWithPriorityOption[] = $name;
                }
                if (\is_array($tag) && true === ($tag['is_failure_transport'] ?? false)) {
                    $failureReceiverNames[] = $name;
                }
                ++$position;
            }
        }
        usort(
            $receiverNamesToSort,
            // sort by priority desc, position asc
            static fn (array $a, array $b): int => ($b['priority'] <=> $a['priority']) ?: ($a['position'] <=> $b['position'])
        );

        return [array_column($receiverNamesToSort, 'name'), $receiversWithPriorityOption, $failureReceiverNames];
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
