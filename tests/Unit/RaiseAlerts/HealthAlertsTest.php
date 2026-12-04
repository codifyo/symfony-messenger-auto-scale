<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\Event\PoolNotConsumingAlert;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolStaleAlert;
use Codifyo\SymfonyMessengerAutoScale\Event\WorkersCrashingAlert;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\CachePoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts\PoolNotConsumingRaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts\PoolStaleRaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts\WorkersCrashingRaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\ArrayContainer;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\StaticGetMessageCount;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class HealthAlertsTest extends TestCase
{
    private InMemoryPoolControlFactory $poolControls;
    private StaticGetMessageCount $messageCount;
    private SupervisorPoolConfig $pool;

    protected function setUp(): void
    {
        $this->poolControls = new InMemoryPoolControlFactory();
        $this->messageCount = new StaticGetMessageCount();
        // A short heartbeat: the pool is stale 3 seconds after its last update.
        $this->pool = new SupervisorPoolConfig('sales', new PoolConfig(attributes: ['heartbeat_interval' => 1]), ['sales']);
    }

    #[Test]
    public function raises_a_stale_alert_when_the_supervisor_stopped_updating_the_pool(): void
    {
        $alerts = new PoolStaleRaiseAlerts($this->poolControls);
        $this->assertSame([], [...$alerts($this->pool)], 'A stopped pool is not stale.');

        $this->poolControls->createForWorker('sales')->updateStatus(PoolStatus::Running);
        $this->assertSame([], [...$alerts($this->pool)]);

        // Last update 10 seconds ago (heartbeat: 1 second).
        $cache = new ArrayAdapter();
        $cachePoolControls = new CachePoolControlFactory($cache);
        $cachePoolControls->createForWorker('sales')->updateStatus(PoolStatus::Running);
        $cache->save($cache->getItem('messenger_auto_scale_consumer_control_sales_updated_at')->set(microtime(true) - 10));
        $raised = [...(new PoolStaleRaiseAlerts($cachePoolControls))($this->pool)];
        $this->assertCount(1, $raised);
        $this->assertInstanceOf(PoolStaleAlert::class, $raised[0]);
        $this->assertSame('sales', $raised[0]->poolName);
        $this->assertSame(gethostname(), $raised[0]->host);
    }

    #[Test]
    public function raises_a_crashing_alert_from_the_fifth_consecutive_crash(): void
    {
        $alerts = new WorkersCrashingRaiseAlerts($this->poolControls);
        $poolControl = $this->poolControls->createForWorker('sales');

        $poolControl->updateCrashStreak(4);
        $this->assertSame([], [...$alerts($this->pool)]);

        $poolControl->updateCrashStreak(5);
        $raised = [...$alerts($this->pool)];
        $this->assertEquals([new WorkersCrashingAlert('sales', 5)], $raised);
    }

    #[Test]
    public function raises_a_not_consuming_alert_when_messages_wait_while_the_pool_does_not_run(): void
    {
        $alerts = new PoolNotConsumingRaiseAlerts($this->poolControls, new ArrayContainer(['sales' => $this->messageCount]));
        $poolControl = $this->poolControls->createForWorker('sales');

        // Stopped, but nothing to consume.
        $this->assertSame([], [...$alerts($this->pool)]);

        // Paused with pending messages.
        $this->messageCount->messageCount = 12;
        $this->poolControls->createForActor('sales')->pause();
        $this->assertEquals([new PoolNotConsumingAlert('sales', 12, PoolStatus::Stopped, false, true)], [...$alerts($this->pool)]);

        // Running: consuming.
        $this->poolControls->createForActor('sales')->resume();
        $poolControl->updateStatus(PoolStatus::Running);
        $this->assertSame([], [...$alerts($this->pool)]);
    }
}
