<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueUnhandledAutoScale;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueueUnhandledAutoScaleTest extends TestCase
{
    #[DataProvider('provide_scaling')]
    #[Test]
    public function scales_one_worker_at_a_time(int $allowQueued, int $allowQueuedPerWorker, int $numProcs, int $sizeOfQueue, int $expectedNumProcs): void
    {
        $autoScale = new QueueUnhandledAutoScale($allowQueued, $allowQueuedPerWorker);

        $response = $autoScale(new AutoScaleRequest(null, 1, $numProcs, $sizeOfQueue, new PoolConfig()));

        $this->assertSame($expectedNumProcs, $response->expectedNumProcs());
    }

    /** @return \Iterator<string, array{int, int, int, int, int}> allowQueued, allowQueuedPerWorker, numProcs, sizeOfQueue, expected */
    public static function provide_scaling(): \Iterator
    {
        yield 'no threshold: any message adds a worker' => [0, 0, 2, 1, 3];
        yield 'empty queue removes a worker' => [0, 0, 2, 0, 1];
        yield 'empty queue, no worker' => [0, 0, 0, 0, 0];
        yield 'first worker' => [0, 0, 0, 5, 1];
        yield 'fixed threshold: below' => [10, 0, 2, 10, 2];
        yield 'fixed threshold: above' => [10, 0, 2, 11, 3];
        yield 'per worker threshold: below' => [0, 10, 3, 30, 3];
        yield 'per worker threshold: above' => [0, 10, 3, 31, 4];
        yield 'fixed threshold wins over the per worker one' => [5, 10, 3, 6, 4];
    }
}
