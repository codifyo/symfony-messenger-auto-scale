<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\DependencyInjection;

use Codifyo\SymfonyMessengerAutoScale\MessengerAutoScaleBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Yaml\Yaml;

/**
 * Characterization test: the expected values are the output of the original krak/schema based
 * configuration for the same input, plus the new options: "pool_control_cache", "busy_dir", "busy_file_prefix" and the "scalers" of the pools.
 */
final class ConfigurationTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Feature/Fixtures';

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $expected
     */
    #[Test]
    #[DataProvider('provideConfigs')]
    public function processes_the_configuration_like_krak_schema(array $input, array $expected): void
    {
        self::assertEquals($expected, (new Processor())->processConfiguration($this->createConfiguration(), [$input]));
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function provideConfigs(): iterable
    {
        yield 'empty config' => [[], [
            'console_path' => '%kernel.project_dir%/bin/console',
            'must_match_all_receivers' => true,
            'pool_control_cache' => 'cache.app',
            'busy_dir' => '%kernel.project_dir%/var/messenger-auto-scale',
            'busy_file_prefix' => 'messenger-busy-',
            'pools' => [],
        ]];

        yield 'auto-scale-config.yaml' => [self::loadFixture('auto-scale-config.yaml'), [
            'console_path' => '%kernel.project_dir%/tests/Feature/Fixtures/console',
            'must_match_all_receivers' => true,
            'pool_control_cache' => 'cache.app',
            'busy_dir' => '%kernel.project_dir%/var/messenger-auto-scale',
            'busy_file_prefix' => 'messenger-busy-',
            'pools' => [
                'sales' => [
                    'min_procs' => 0,
                    'max_procs' => 5,
                    'receivers' => 'sales*',
                    'heartbeat_interval' => 5,
                    'worker_command_options' => [],
                    'php_options' => [],
                    'env' => [],
                    'scalers' => [],
                ],
                'default' => [
                    'min_procs' => 0,
                    'max_procs' => 5,
                    'backed_up_alert_threshold' => 100,
                    'receivers' => '*',
                    'heartbeat_interval' => 10,
                    'worker_command_options' => [],
                    'php_options' => [],
                    'env' => [],
                    'scalers' => [],
                ],
            ],
        ]];

        yield 'auto-scale-config-with-missing-receivers-disabled.yaml' => [self::loadFixture('auto-scale-config-with-missing-receivers-disabled.yaml'), [
            'console_path' => '%kernel.project_dir%/bin/console',
            'must_match_all_receivers' => false,
            'pool_control_cache' => 'cache.app',
            'busy_dir' => '%kernel.project_dir%/var/messenger-auto-scale',
            'busy_file_prefix' => 'messenger-busy-',
            'pools' => [
                'sales' => [
                    'receivers' => 'sales*',
                    'worker_command_options' => [],
                    'php_options' => [],
                    'env' => [],
                    'scalers' => [],
                ],
            ],
        ]];

        yield 'worker command, options and extra keys' => [[
            'pool_control_cache' => 'cache.redis',
            'busy_dir' => '%kernel.project_dir%/var/messenger-auto-scale',
            'busy_file_prefix' => 'messenger-busy-',
            'pools' => ['p' => [
                'receivers' => 'a',
                'worker_command' => 'x:y',
                'worker_command_options' => ['--a', '--b=1'],
                'scalers' => [],
                'extra' => ['k' => 1],
            ]],
        ], [
            'console_path' => '%kernel.project_dir%/bin/console',
            'must_match_all_receivers' => true,
            'pool_control_cache' => 'cache.redis',
            'busy_dir' => '%kernel.project_dir%/var/messenger-auto-scale',
            'busy_file_prefix' => 'messenger-busy-',
            'pools' => ['p' => [
                'receivers' => 'a',
                'worker_command' => 'x:y',
                'worker_command_options' => ['--a', '--b=1'],
                'scalers' => [],
                'extra' => ['k' => 1],
                'php_options' => [],
                'env' => [],
            ]],
        ]];
    }

    private function createConfiguration(): ConfigurationInterface
    {
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.debug' => true,
        ]));
        $extension = (new MessengerAutoScaleBundle())->getContainerExtension();
        $configuration = $extension instanceof ConfigurationExtensionInterface ? $extension->getConfiguration([], $container) : null;
        if (!$configuration instanceof ConfigurationInterface) {
            throw new \LogicException('The bundle must expose its configuration.');
        }

        return $configuration;
    }

    /** @return array<string, mixed> */
    private static function loadFixture(string $file): array
    {
        $config = Yaml::parseFile(self::FIXTURES.'/'.$file);
        if (!\is_array($config) || !\is_array($config['messenger_auto_scale'] ?? null)) {
            throw new \LogicException(\sprintf('The fixture "%s" has no messenger_auto_scale configuration.', $file));
        }

        /** @var array<string, mixed> */
        return $config['messenger_auto_scale'];
    }
}
