<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerChainBuilder;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory\DebounceScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory\MinMaxScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory\QueueSizeScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\Factory\QueueUnhandledScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ArrayContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScalerFactoriesTest extends TestCase
{
    /**
     * @param class-string<AutoScalerFactory> $factoryClass
     * @param array<string, mixed>            $options
     * @param array<string, mixed>            $expected
     */
    #[DataProvider('provide_valid_options')]
    #[Test]
    public function resolves_the_options_with_their_defaults(string $factoryClass, array $options, array $expected): void
    {
        $this->assertSame($expected, $factoryClass::resolveOptions($options));
    }

    /** @return \Iterator<string, array{class-string<AutoScalerFactory>, array<string, mixed>, array<string, mixed>}> */
    public static function provide_valid_options(): \Iterator
    {
        yield 'queue-size: defaults' => [QueueSizeScalerFactory::class, [], ['message_rate' => null]];
        yield 'queue-size' => [QueueSizeScalerFactory::class, ['message_rate' => 10], ['message_rate' => 10]];
        yield 'queue-unhandled: defaults' => [QueueUnhandledScalerFactory::class, [], ['allow_queued' => 0, 'allow_queued_per_worker' => 0]];
        yield 'queue-unhandled' => [QueueUnhandledScalerFactory::class, ['allow_queued_per_worker' => 10], ['allow_queued' => 0, 'allow_queued_per_worker' => 10]];
        yield 'min-max' => [MinMaxScalerFactory::class, ['max_procs' => 10], ['min_procs' => null, 'max_procs' => 10]];
        yield 'debounce' => [DebounceScalerFactory::class, ['scale_down_threshold_seconds' => 30], ['scale_up_threshold_seconds' => null, 'scale_down_threshold_seconds' => 30]];
    }

    /**
     * @param class-string<AutoScalerFactory> $factoryClass
     * @param array<string, mixed>            $options
     */
    #[DataProvider('provide_invalid_options')]
    #[Test]
    public function rejects_invalid_options(string $factoryClass, array $options, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $factoryClass::resolveOptions($options);
    }

    /** @return \Iterator<string, array{class-string<AutoScalerFactory>, array<string, mixed>, string}> */
    public static function provide_invalid_options(): \Iterator
    {
        yield 'unknown option' => [MinMaxScalerFactory::class, ['max' => 10], 'Unknown option(s) "max", the available options are "min_procs", "max_procs".'];
        yield 'not an integer' => [QueueSizeScalerFactory::class, ['message_rate' => '10'], 'The option "message_rate" must be a non-negative integer, string given.'];
        yield 'negative' => [DebounceScalerFactory::class, ['scale_up_threshold_seconds' => -1], 'The option "scale_up_threshold_seconds" must be a non-negative integer, int given.'];
        yield 'zero message rate' => [QueueSizeScalerFactory::class, ['message_rate' => 0], 'The option "message_rate" must be greater than 0.'];
        yield 'min greater than max' => [MinMaxScalerFactory::class, ['min_procs' => 5, 'max_procs' => 2], 'The option "min_procs" (5) must not be greater than "max_procs" (2).'];
    }

    #[Test]
    public function builds_the_chain_outermost_first(): void
    {
        $builder = new AutoScalerChainBuilder(new ArrayContainer([
            'min-max' => new MinMaxScalerFactory(),
            'queue-size' => new QueueSizeScalerFactory(),
        ]));

        // queue-size computes ceil(95 / 10) = 10 workers, then min-max clips to 4.
        $autoScale = $builder->build([
            ['type' => 'min-max', 'min_procs' => 1, 'max_procs' => 4],
            ['type' => 'queue-size', 'message_rate' => 10],
        ]);

        $this->assertSame(4, $autoScale(new AutoScaleRequest(null, null, 0, 95, new PoolConfig()))->expectedNumProcs());
        $this->assertSame(1, $autoScale(new AutoScaleRequest(null, null, 0, 0, new PoolConfig()))->expectedNumProcs());
    }

    #[Test]
    public function scaler_options_take_precedence_over_the_pool_config(): void
    {
        $builder = new AutoScalerChainBuilder(new ArrayContainer(['queue-size' => new QueueSizeScalerFactory()]));
        $poolConfig = (new PoolConfig())->withMessageRate(100);

        $this->assertSame(5, $builder->build([['type' => 'queue-size', 'message_rate' => 10]])(new AutoScaleRequest(null, null, 0, 50, $poolConfig))->expectedNumProcs());
        $this->assertSame(1, $builder->build([['type' => 'queue-size', 'message_rate' => null]])(new AutoScaleRequest(null, null, 0, 50, $poolConfig))->expectedNumProcs());
    }
}
