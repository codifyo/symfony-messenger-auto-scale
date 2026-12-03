<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleResponse;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\MinMaxClipAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AutoScaleTest extends TestCase
{
    private AutoScale $autoScale;
    private PoolConfig $poolConfig;
    private AutoScaleResponse $autoScaleResp;

    /** @var array<string, mixed>|null */
    private ?array $autoScaleState = null;
    private ?int $timeSinceLastCall = null;

    protected function setUp(): void
    {
        $this->poolConfig = new PoolConfig();
    }

    #[DataProvider('provide_for_min_max_boundaries')]
    #[Test]
    public function can_clip_to_min_max_boundaries(int $numProcs, int $expectedNumProcs): void
    {
        $this->given_there_is_a_static_auto_scale_at($numProcs);
        $this->given_there_is_a_wrapping_min_max_auto_scale();
        $this->given_the_pool_config_has_min_max(1, 5);
        $this->when_auto_scale_occurs();
        $this->then_expected_num_procs_is($expectedNumProcs);
    }

    /** @return \Iterator<string, array{int, int}> */
    public static function provide_for_min_max_boundaries(): \Iterator
    {
        yield 'below min' => [0, 1];
        yield 'ok' => [3, 3];
        yield 'above max' => [6, 5];
    }

    /** A missing min_procs or max_procs means "no limit" (it used to crash the supervisor with a TypeError). */
    #[DataProvider('provide_for_open_min_max_boundaries')]
    #[Test]
    public function does_not_clip_to_a_missing_boundary(?int $min, ?int $max, int $numProcs, int $expectedNumProcs): void
    {
        $this->given_there_is_a_static_auto_scale_at($numProcs);
        $this->given_there_is_a_wrapping_min_max_auto_scale();
        $this->given_the_pool_config_has_min_max($min, $max);
        $this->when_auto_scale_occurs();
        $this->then_expected_num_procs_is($expectedNumProcs);
    }

    /** @return \Iterator<string, array{?int, ?int, int, int}> */
    public static function provide_for_open_min_max_boundaries(): \Iterator
    {
        yield 'no max' => [1, null, 50, 50];
        yield 'no max, below min' => [1, null, 0, 1];
        yield 'no min' => [null, 5, 0, 0];
        yield 'no min, above max' => [null, 5, 6, 5];
        yield 'no boundary' => [null, null, 7, 7];
    }

    #[DataProvider('provide_for_queue_size_and_message_rate')]
    #[Test]
    public function can_determine_num_procs_on_queue_size_and_message_rate(int $queueSize, int $messageRate, int $expectedNumProcs): void
    {
        $this->given_there_is_a_queue_size_threshold_auto_scale();
        $this->given_the_pool_config_has_message_rate($messageRate);
        $this->when_auto_scale_occurs($queueSize);
        $this->then_expected_num_procs_is($expectedNumProcs);
    }

    public static function provide_for_queue_size_and_message_rate(): \Iterator
    {
        yield 'queue@0,100' => [0, 100, 0];
        yield 'queue@50,100' => [50, 100, 1];
        yield 'queue@100,100' => [100, 100, 1];
        yield 'queue@101,100' => [101, 100, 2];
        yield 'queue@200,100' => [200, 100, 2];
        yield 'queue@201,100' => [201, 100, 3];
        yield 'queue@53,5' => [53, 5, 11];
        yield 'queue@57,5' => [57, 5, 12];
    }

    /**
     * @param list<array{int, int}> $runs array of tuples where first element is queueSize and next element is current num procs
     */
    #[DataProvider('provide_for_debouncing')]
    #[Test]
    public function debounces_auto_scaling(array $runs, int $expectedProcs): void
    {
        $this->given_there_is_a_queue_size_threshold_auto_scale();
        $this->given_there_is_a_wrapping_debouncing_auto_scale();
        $this->given_the_pool_config_has_message_rate(1);
        $this->given_the_time_since_last_call_is(1);
        $this->given_the_pool_config_has_scale_up_threshold_of(2);
        $this->given_the_pool_config_has_scale_down_threshold_of(4);
        $this->when_auto_scale_occurs_n_times($runs);
        $this->then_expected_num_procs_is($expectedProcs);
    }

    public static function provide_for_debouncing(): \Iterator
    {
        yield 'no debouncing on first auto scale up' => [[
            [2, 0],
        ], 2];
        yield 'debounces scale up before threshold is met' => [[
            [1, 0],
            [1, 1],
            [2, 1],
            [2, 1],
        ], 1];
        yield 'debounces scale up until threshold is met' => [[
            [1, 0],
            [1, 1],
            [2, 1],
            [3, 1],
            [2, 1],
        ], 2];
        yield 'resets debounce state if expected num procs matches current procs' => [[
            [1, 0],
            [1, 1],
            [2, 1],
            [2, 1],
            [1, 1],
            [2, 1],
        ], 1];
        yield 'resets debounce state if needed scale direction changes' => [[
            [1, 0],
            [1, 1],
            [2, 1],
            [2, 1],
            [0, 1],
            [2, 1],
        ], 1];
        yield 'prevents scale up debounce if scaling from 0' => [[
            [0, 0],
            [0, 0],
            [4, 0],
        ], 4];
        yield 'resets threshold after first scale event' => [[
            [1, 0],
            [2, 1],
            [2, 1],
            [2, 1],
            [3, 2],
            [3, 2],
        ], 2];
        yield 'multiple scale up events' => [[
            [1, 0],
            [2, 1],
            [2, 1],
            [2, 1],
            [3, 2],
            [3, 2],
            [3, 2],
        ], 3];
        yield 'debounces on scale down' => [[
            [2, 0],
            [0, 2],
        ], 2];
        yield 'finishes debounces on scale down' => [[
            [2, 0],
            [0, 2],
            [0, 2],
            [0, 2],
            [0, 2],
            [0, 2],
        ], 0];
    }

    private function given_there_is_a_static_auto_scale_at(int $numProcs): void
    {
        $this->autoScale = new class($numProcs) implements AutoScale {
            public function __construct(private readonly int $expectedNumProcs)
            {
            }

            public function __invoke(AutoScaleRequest $req): AutoScaleResponse
            {
                return new AutoScaleResponse($req->state(), $this->expectedNumProcs);
            }
        };
    }

    private function given_there_is_a_queue_size_threshold_auto_scale(): void
    {
        $this->autoScale = new QueueSizeMessageRateAutoScale();
    }

    private function given_there_is_a_wrapping_min_max_auto_scale(): void
    {
        $this->autoScale = new MinMaxClipAutoScale($this->autoScale);
    }

    private function given_there_is_a_wrapping_debouncing_auto_scale(): void
    {
        $this->autoScale = new DebouncingAutoScale($this->autoScale);
    }

    private function given_the_pool_config_has_min_max(?int $min, ?int $max): void
    {
        $this->poolConfig = $this->poolConfig->withMinMax($min, $max);
    }

    private function given_the_pool_config_has_message_rate(int $messageRate): void
    {
        $this->poolConfig = $this->poolConfig->withMessageRate($messageRate);
    }

    private function given_the_pool_config_has_scale_up_threshold_of(int $threshold): void
    {
        $this->poolConfig = $this->poolConfig->withScaleUpThresholdSeconds($threshold);
    }

    private function given_the_pool_config_has_scale_down_threshold_of(int $threshold): void
    {
        $this->poolConfig = $this->poolConfig->withScaleDownThresholdSeconds($threshold);
    }

    private function given_the_time_since_last_call_is(?int $timeSinceLastCall): void
    {
        $this->timeSinceLastCall = $timeSinceLastCall;
    }

    private function when_auto_scale_occurs(int $queueSize = 1, int $numProcs = 1): void
    {
        $this->autoScaleResp = ($this->autoScale)(new AutoScaleRequest($this->autoScaleState, $this->timeSinceLastCall, $numProcs, $queueSize, $this->poolConfig));
        $this->autoScaleState = $this->autoScaleResp->state();
    }

    /** @param list<array{int, int}> $args */
    private function when_auto_scale_occurs_n_times(array $args): void
    {
        foreach ($args as [$queueSize, $numProcs]) {
            $this->when_auto_scale_occurs($queueSize, $numProcs);
        }
    }

    private function then_expected_num_procs_is(int $expected): void
    {
        $this->assertEquals($expected, $this->autoScaleResp->expectedNumProcs());
    }
}
