<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type PoolControls array{PoolControl\WorkerPoolControl, PoolControl\ActorPoolControl}
 */
abstract class PoolControlTestOutline extends TestCase
{
    /** @return PoolControls the worker and actor controls of the same pool */
    abstract public function createPoolControls(): array;

    /** @return PoolControls */
    #[Test]
    public function can_start_pool(): array
    {
        $tup = $this->createPoolControls();
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Running);
        $workerPoolControl->scaleWorkers(0);

        $this->assertEquals(0, $workerPoolControl->getNumWorkers());
        $this->assertEquals(PoolStatus::Running, $workerPoolControl->getStatus());
        $this->assertFalse($workerPoolControl->shouldStop());
        $this->assertNull($workerPoolControl->getPoolConfig());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_start_pool')]
    #[Test]
    public function can_scale_workers(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->scaleWorkers(5);

        $this->assertEquals(5, $actorPoolControl->getNumWorkers());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_scale_workers')]
    #[Test]
    public function can_update_pool_config(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $actorPoolControl->updatePoolConfig(new PoolConfig(5, 10, 50));

        $this->assertEquals(5, $workerPoolControl->getPoolConfig()?->minProcs());
        $this->assertEquals(10, $workerPoolControl->getPoolConfig()?->maxProcs());
        $this->assertEquals(50, $workerPoolControl->getPoolConfig()?->messageRate());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_update_pool_config')]
    #[Test]
    public function can_request_a_restart(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $actorPoolControl->restart();

        $this->assertTrue($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Running, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_request_a_restart')]
    #[Test]
    public function can_mark_consumer_stopping(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Stopping);

        $this->assertFalse($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Stopping, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_mark_consumer_stopping')]
    #[Test]
    public function can_finish_restart(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Running);

        $this->assertFalse($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Running, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_finish_restart')]
    #[Test]
    public function can_request_a_pause(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $actorPoolControl->pause();

        $this->assertTrue($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Running, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_request_a_pause')]
    #[Test]
    public function can_start_pausing_pool(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Stopping);

        $this->assertTrue($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Stopping, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_start_pausing_pool')]
    #[Test]
    public function can_pause_a_pool(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Stopped);

        $this->assertTrue($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Stopped, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_pause_a_pool')]
    #[Test]
    public function can_request_resume_a_pool(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $actorPoolControl->resume();

        $this->assertFalse($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Stopped, $workerPoolControl->getStatus());

        return $tup;
    }

    /**
     * @param PoolControls $tup
     *
     * @return PoolControls
     */
    #[Depends('can_request_resume_a_pool')]
    #[Test]
    public function can_resume_a_pool(array $tup): array
    {
        [$workerPoolControl, $actorPoolControl] = $tup;

        $workerPoolControl->updateStatus(PoolStatus::Running);

        $this->assertFalse($workerPoolControl->shouldStop());
        $this->assertEquals(PoolStatus::Running, $workerPoolControl->getStatus());

        return $tup;
    }
}
