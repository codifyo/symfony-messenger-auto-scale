<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerChainBuilder;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\RequiresSupervisorPoolConfigs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The "scalers" chains of the pools: validation at compile time and chains built at runtime. */
final class ScalersTest extends TestCase
{
    use InitsKernel;

    private const MESSENGER_CONFIG = __DIR__.'/../Fixtures/messenger-config.yaml';

    #[Test]
    public function resolves_the_scalers_with_their_default_options(): void
    {
        $this->bootWithPools(<<<'YAML'
            catalog:
              receivers: "*"
              scalers:
                - { type: min-max, max_procs: 3 }
                - { type: debounce }
                - { type: queue-unhandled, allow_queued_per_worker: 10 }
            YAML);

        $this->assertSame([
            ['type' => 'min-max', 'min_procs' => null, 'max_procs' => 3],
            ['type' => 'debounce', 'scale_up_threshold_seconds' => null, 'scale_down_threshold_seconds' => null],
            ['type' => 'queue-unhandled', 'allow_queued' => 0, 'allow_queued_per_worker' => 10],
        ], $this->getPool('catalog')->poolConfig()->scalers());
    }

    #[Test]
    public function pools_without_scalers_use_the_default_scaler(): void
    {
        $this->bootWithPools(<<<'YAML'
            catalog: { receivers: "*", min_procs: 1, max_procs: 5 }
            YAML);

        $this->assertNull($this->getPool('catalog')->poolConfig()->scalers());
    }

    #[Test]
    public function builds_the_chain_of_a_pool_with_a_custom_scaler(): void
    {
        $this->bootWithPools(<<<'YAML'
            catalog:
              receivers: "*"
              scalers:
                - { type: min-max, max_procs: 3 }
                - { type: fixed, procs: 7 }
            YAML);

        $scalers = $this->getPool('catalog')->poolConfig()->scalers();
        $this->assertNotNull($scalers);
        $autoScale = $this->getService(AutoScalerChainBuilder::class, AutoScalerChainBuilder::class)->build($scalers);

        // The custom "fixed" scaler asks for 7 workers, min-max clips to 3.
        $this->assertSame(3, $autoScale(new AutoScaleRequest(null, null, 0, 0, new PoolConfig()))->expectedNumProcs());
    }

    #[DataProvider('provide_invalid_scalers')]
    #[Test]
    public function rejects_invalid_scalers(string $pools, string $expectedMessage): void
    {
        try {
            $this->bootWithPools($pools);
            $this->fail('The kernel should not boot.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }
    }

    /** @return \Iterator<string, array{string, string}> */
    public static function provide_invalid_scalers(): \Iterator
    {
        yield 'unknown type' => [<<<'YAML'
            catalog: { receivers: "*", scalers: [{ type: queue-length }] }
            YAML, 'The pool "catalog" uses the unknown scaler type "queue-length". Available types: '];

        yield 'unknown option' => [<<<'YAML'
            catalog: { receivers: "*", scalers: [{ type: min-max, max: 3 }, { type: queue-size }] }
            YAML, 'Invalid options for the scaler "min-max" of the pool "catalog": Unknown option(s) "max"'];

        yield 'invalid option' => [<<<'YAML'
            catalog: { receivers: "*", scalers: [{ type: queue-size, message_rate: lots }] }
            YAML, 'Invalid options for the scaler "queue-size" of the pool "catalog": The option "message_rate" must be a non-negative integer, string given.'];

        yield 'no base scaler at the end' => [<<<'YAML'
            catalog: { receivers: "*", scalers: [{ type: queue-size }, { type: min-max, max_procs: 3 }] }
            YAML, 'The scaler "queue-size" of the pool "catalog" computes the number of workers on its own: it must be the last scaler of the chain.'];

        yield 'only a wrapping scaler' => [<<<'YAML'
            catalog: { receivers: "*", scalers: [{ type: debounce }] }
            YAML, 'The last scaler of the pool "catalog" must compute the number of workers'];

        yield 'scalers and legacy keys' => [<<<'YAML'
            catalog: { receivers: "*", max_procs: 3, scalers: [{ type: queue-size }] }
            YAML, 'The pool "catalog" configures both "scalers" and "max_procs"'];
    }

    private function bootWithPools(string $pools): void
    {
        $this->given_the_kernel_is_booted_with_config_resources([
            self::MESSENGER_CONFIG,
            $this->writeAutoScaleConfig("must_match_all_receivers: false\npools:\n".preg_replace('/^/m', '  ', $pools)),
        ]);
    }

    private function getPool(string $name): SupervisorPoolConfig
    {
        foreach ($this->getService(RequiresSupervisorPoolConfigs::class, RequiresSupervisorPoolConfigs::class)->poolConfigs as $poolConfig) {
            if ($name === $poolConfig->name()) {
                return $poolConfig;
            }
        }

        throw new \LogicException(\sprintf('No pool "%s".', $name));
    }
}
