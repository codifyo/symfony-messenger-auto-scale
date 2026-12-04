<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\SupervisorControl;

use Codifyo\SymfonyMessengerAutoScale\SupervisorControl\CacheSupervisorControl;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CacheSupervisorControlTest extends TestCase
{
    private float $now = 1000.0;
    private CacheSupervisorControl $control;

    protected function setUp(): void
    {
        $this->control = new CacheSupervisorControl(new ArrayAdapter(), fn (): float => $this->now);
    }

    #[Test]
    public function no_request_by_default(): void
    {
        $this->assertFalse($this->control->isShutdownRequested('web-1', 0.0));
    }

    #[Test]
    public function a_request_for_all_hosts_stops_the_supervisors_started_before_it(): void
    {
        $this->control->requestShutdown();

        $this->assertTrue($this->control->isShutdownRequested('web-1', 999.0));
        $this->assertTrue($this->control->isShutdownRequested('web-2', 999.0));
        $this->assertFalse($this->control->isShutdownRequested('web-1', 1001.0), 'A supervisor started after the request keeps running.');
    }

    #[Test]
    public function a_request_for_a_host_only_stops_its_supervisors(): void
    {
        $this->control->requestShutdown('web-1.example.com');

        $this->assertTrue($this->control->isShutdownRequested('web-1.example.com', 999.0));
        $this->assertFalse($this->control->isShutdownRequested('web-2.example.com', 999.0));
    }
}
