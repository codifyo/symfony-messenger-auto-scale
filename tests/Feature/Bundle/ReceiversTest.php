<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\RequiresSupervisorPoolConfigs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Assignment of the messenger receivers to the pools: glob patterns, lists of names, priority and validation.
 *
 * Transports of messenger-config.yaml: catalog, sales, sales_order.
 * Transports of messenger-config-with-priority.yaml: catalog_low (priority -1), catalog, catalog_highest (2),
 * catalog_high (1).
 */
final class ReceiversTest extends TestCase
{
    use InitsKernel;

    private const MESSENGER_CONFIG = __DIR__.'/../Fixtures/messenger-config.yaml';
    private const MESSENGER_CONFIG_WITH_PRIORITY = __DIR__.'/../Fixtures/messenger-config-with-priority.yaml';
    private const MESSENGER_CONFIG_WITH_FAILURE_TRANSPORT = __DIR__.'/../Fixtures/messenger-config-with-failure-transport.yaml';

    /**
     * @param array<string, list<string>> $expectedReceiversByPool
     */
    #[DataProvider('provide_valid_configs')]
    #[Test]
    public function assigns_the_receivers_to_the_pools(string $messengerConfig, string $autoScaleConfig, array $expectedReceiversByPool): void
    {
        $this->given_the_kernel_is_booted_with_config_resources([$messengerConfig, $this->writeAutoScaleConfig($autoScaleConfig)]);

        $receiversByPool = [];
        foreach ($this->getService(RequiresSupervisorPoolConfigs::class, RequiresSupervisorPoolConfigs::class)->poolConfigs as $poolConfig) {
            $receiversByPool[$poolConfig->name()] = $poolConfig->receiverIds();
        }

        $this->assertSame($expectedReceiversByPool, $receiversByPool);
    }

    /** @return \Iterator<string, array{string, string, array<string, list<string>>}> */
    public static function provide_valid_configs(): \Iterator
    {
        yield 'glob patterns (krak config)' => [self::MESSENGER_CONFIG, <<<'YAML'
            pools:
              sales: { receivers: "sales*" }
              default: { receivers: "*" }
            YAML, ['sales' => ['sales', 'sales_order'], 'default' => ['catalog']]];

        yield 'list of receivers, in the listed order' => [self::MESSENGER_CONFIG, <<<'YAML'
            pools:
              sales: { receivers: [sales_order, sales] }
              catalog: { receivers: [catalog] }
            YAML, ['sales' => ['sales_order', 'sales'], 'catalog' => ['catalog']]];

        yield 'listed receivers are reserved: a previous glob cannot take them' => [self::MESSENGER_CONFIG, <<<'YAML'
            pools:
              default: { receivers: "*" }
              sales: { receivers: [sales] }
            YAML, ['default' => ['catalog', 'sales_order'], 'sales' => ['sales']]];

        yield 'glob: sorted by the transport priority option' => [self::MESSENGER_CONFIG_WITH_PRIORITY, <<<'YAML'
            pools:
              catalog: { receivers: "catalog*" }
            YAML, ['catalog' => ['catalog_highest', 'catalog_high', 'catalog', 'catalog_low']]];

        yield 'list: the listed order wins over the transport priority option' => [self::MESSENGER_CONFIG_WITH_PRIORITY, <<<'YAML'
            pools:
              catalog: { receivers: [catalog_low, catalog, catalog_high, catalog_highest] }
            YAML, ['catalog' => ['catalog_low', 'catalog', 'catalog_high', 'catalog_highest']]];

        yield 'glob: the failure transport is not matched, nor required by must_match_all_receivers' => [self::MESSENGER_CONFIG_WITH_FAILURE_TRANSPORT, <<<'YAML'
            pools:
              default: { receivers: "*" }
            YAML, ['default' => ['sales', 'catalog']]];

        yield 'list: the failure transport can be consumed explicitly' => [self::MESSENGER_CONFIG_WITH_FAILURE_TRANSPORT, <<<'YAML'
            pools:
              failed: { receivers: [failed] }
              default: { receivers: "*" }
            YAML, ['failed' => ['failed'], 'default' => ['sales', 'catalog']]];
    }

    #[Test]
    public function deprecates_the_transport_priority_option_with_a_glob(): void
    {
        // A unique configuration, so that the container is compiled by this test.
        $deprecations = $this->bootAndCollectDeprecations([self::MESSENGER_CONFIG_WITH_PRIORITY, $this->writeAutoScaleConfig(<<<YAML
            # Compiled at {$this->uniqueId()}
            pools:
              catalog: { receivers: "catalog*" }
            YAML)]);

        $this->assertContains(
            'Since codifyo/symfony-messenger-auto-scale 1.0: Ordering the receivers of the pool "catalog" with the "priority" option of their transport (catalog_highest, catalog_high, catalog_low) is deprecated: list the receivers of the pool in priority order instead, e.g. receivers: [catalog_highest, catalog_high, catalog_low]. The official Messenger transports (Redis, AMQP, Doctrine) reject this option.',
            $deprecations
        );
    }

    #[Test]
    public function does_not_deprecate_the_transport_priority_option_with_a_list(): void
    {
        $deprecations = $this->bootAndCollectDeprecations([self::MESSENGER_CONFIG_WITH_PRIORITY, $this->writeAutoScaleConfig(<<<YAML
            # Compiled at {$this->uniqueId()}
            pools:
              catalog: { receivers: [catalog_highest, catalog_high, catalog, catalog_low] }
            YAML)]);

        $this->assertSame([], array_values(array_filter($deprecations, static fn (string $deprecation): bool => str_contains($deprecation, '"priority" option'))));
    }

    /** @param class-string<\Throwable> $expectedException */
    #[DataProvider('provide_invalid_configs')]
    #[Test]
    public function rejects_invalid_receivers(string $autoScaleConfig, string $expectedException, string $expectedMessage): void
    {
        try {
            $this->given_the_kernel_is_booted_with_config_resources([self::MESSENGER_CONFIG, $this->writeAutoScaleConfig($autoScaleConfig)]);
            $this->fail('The kernel should not boot.');
        } catch (\Exception $exception) {
            $this->assertInstanceOf($expectedException, $exception);
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }
    }

    /** @return \Iterator<string, array{string, class-string<\Throwable>, string}> */
    public static function provide_invalid_configs(): \Iterator
    {
        yield 'unknown receiver' => [<<<'YAML'
            pools:
              sales: { receivers: [sales, sale_order] }
              default: { receivers: "*" }
            YAML, \LogicException::class, 'The pool "sales" lists the unknown receiver "sale_order". Available receivers: catalog, sales, sales_order.'];

        yield 'receiver listed by two pools' => [<<<'YAML'
            pools:
              sales: { receivers: [sales, sales_order] }
              orders: { receivers: [sales_order] }
              default: { receivers: "*" }
            YAML, \LogicException::class, 'The receiver "sales_order" is listed by several pools ("sales" and "orders")'];

        yield 'glob matching no receiver' => [<<<'YAML'
            pools:
              sales: { receivers: "sales*" }
              orders: { receivers: "order*" }
              default: { receivers: "*" }
            YAML, \LogicException::class, 'The receivers "order*" of the pool "orders" do not match any receiver. Available receivers: catalog.'];

        yield 'missing receivers' => [<<<'YAML'
            pools:
              sales: { min_procs: 1 }
            YAML, InvalidConfigurationException::class, '"receivers"'];

        yield 'empty list of receivers' => [<<<'YAML'
            pools:
              sales: { receivers: [] }
            YAML, InvalidConfigurationException::class, 'The receivers of a pool must be a non-empty glob pattern or a non-empty list of receiver names'];

        yield 'not a list of names' => [<<<'YAML'
            pools:
              sales: { receivers: { first: sales } }
            YAML, InvalidConfigurationException::class, 'The receivers of a pool must be a non-empty glob pattern or a non-empty list of receiver names'];

        yield 'invalid name of environment variable' => [<<<'YAML'
            pools:
              sales: { receivers: "*", env: { "APP-WORKER": "1" } }
            YAML, InvalidConfigurationException::class, 'The names of the environment variables of the workers must only contain letters, digits and underscores'];
    }

    /**
     * Boots the kernel and returns the deprecations triggered meanwhile (the kernel does not collect them under PHPUnit).
     *
     * @param list<string> $configFiles
     *
     * @return list<string>
     */
    private function bootAndCollectDeprecations(array $configFiles): array
    {
        $deprecations = [];
        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            if (\E_USER_DEPRECATED !== $type) {
                return false;
            }
            $deprecations[] = $message;

            return true;
        });
        try {
            $this->given_the_kernel_is_booted_with_config_resources($configFiles);
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    private function uniqueId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
