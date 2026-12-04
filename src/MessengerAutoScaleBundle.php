<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\DependencyInjection\BuildSupervisorPoolConfigCompilerPass;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class MessengerAutoScaleBundle extends AbstractBundle
{
    public const TAG_RAISE_ALERTS = 'messenger_auto_scale.raise_alerts';

    /** Parameter holding the processed bundle configuration, consumed by the compiler pass. */
    public const CONFIG_PARAMETER = 'messenger_auto_scale.config';

    protected string $extensionAlias = 'messenger_auto_scale';

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new BuildSupervisorPoolConfigCompilerPass());
        $container->registerForAutoconfiguration(RaiseAlerts::class)->addTag(self::TAG_RAISE_ALERTS);
        $container->registerForAutoconfiguration(AutoScalerFactory::class)->addTag(AutoScalerFactory::TAG);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $definition->rootNode();
        $rootNode
            ->children()
                ->scalarNode('console_path')
                    ->info('Path to the console used to launch the workers.')
                    ->defaultValue('%kernel.project_dir%/bin/console')
                ->end()
                ->booleanNode('must_match_all_receivers')
                    ->info('Throw an exception if a messenger receiver is not consumed by any pool.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('pool_control_cache')
                    ->info('Id of the PSR-6 cache pool service used to share the state of the pools between processes.')
                    ->defaultValue('cache.app')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('busy_dir')
                    ->info('Directory of the busy markers of the workers (a local directory: one per machine or container).')
                    ->defaultValue('%kernel.project_dir%/var/messenger-auto-scale')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('busy_file_prefix')
                    ->info('Prefix of the busy marker files, followed by the pid of the worker.')
                    ->defaultValue('messenger-busy-')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('pools')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        // Unknown keys (e.g. heartbeat_interval) are kept and exposed through PoolConfig::attributes().
                        ->ignoreExtraKeys(false)
                        ->children()
                            ->integerNode('min_procs')->end()
                            ->integerNode('max_procs')->end()
                            ->integerNode('message_rate')->end()
                            ->integerNode('scale_up_threshold_seconds')->end()
                            ->integerNode('scale_down_threshold_seconds')->end()
                            ->scalarNode('worker_command')->end()
                            ->arrayNode('worker_command_options')
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('php_options')
                                ->info('Options of the PHP binary running the workers, e.g. ["-d", "memory_limit=512M"].')
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('env')
                                ->info('Environment variables of the workers, added to those of the supervisor, e.g. {APP_WORKER: "1"}.')
                                ->useAttributeAsKey('name')
                                ->normalizeKeys(false)
                                ->scalarPrototype()->end()
                                ->validate()
                                    ->ifTrue(static fn (array $env): bool => [] !== array_filter(array_keys($env), static fn (int|string $name): bool => 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name)))
                                    ->thenInvalid('The names of the environment variables of the workers must only contain letters, digits and underscores (not starting with a digit), %s given.')
                                ->end()
                            ->end()
                            ->integerNode('backed_up_alert_threshold')->end()
                            ->integerNode('stop_deadline')
                                ->info('Seconds to wait for the workers to finish their message when the pool stops, before killing them. Not set or null: wait indefinitely; 0: kill them immediately.')
                                ->min(0)
                            ->end()
                            ->arrayNode('scalers')
                                ->info('Chain of scalers computing the number of workers, outermost first, e.g. [{type: min-max, max_procs: 10}, {type: queue-size}]. Replaces min_procs, max_procs, message_rate and scale_*_threshold_seconds.')
                                ->arrayPrototype()
                                    // The options depend on the type: they are validated by the scaler factories.
                                    ->ignoreExtraKeys(false)
                                    ->children()
                                        ->scalarNode('type')->isRequired()->cannotBeEmpty()->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->variableNode('receivers')
                                ->info('Receivers consumed by the pool: a glob pattern (e.g. "sales*") or a list of receiver names, in priority order.')
                                ->isRequired()
                                ->validate()
                                    ->ifTrue(static fn (mixed $receivers): bool => !self::isValidReceivers($receivers))
                                    ->thenInvalid('The receivers of a pool must be a non-empty glob pattern or a non-empty list of receiver names, %s given.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    private static function isValidReceivers(mixed $receivers): bool
    {
        if (\is_string($receivers)) {
            return '' !== trim($receivers);
        }

        if (!\is_array($receivers) || [] === $receivers || !array_is_list($receivers)) {
            return false;
        }

        foreach ($receivers as $receiver) {
            if (!\is_string($receiver) || '' === trim($receiver)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{console_path: string, must_match_all_receivers: bool, pool_control_cache: string, busy_dir: string, busy_file_prefix: string, pools: array<string, array<string, mixed>>} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import(\dirname(__DIR__).'/config/services.yaml');

        $builder->setParameter(self::CONFIG_PARAMETER, $config);
        $builder->setParameter('messenger_auto_scale.console_path', $config['console_path']);
        $builder->setAlias('messenger_auto_scale.pool_control_cache', $config['pool_control_cache']);
        $builder->setParameter('messenger_auto_scale.busy_dir', $config['busy_dir']);
        $builder->setParameter('messenger_auto_scale.busy_file_prefix', $config['busy_file_prefix']);
    }
}
