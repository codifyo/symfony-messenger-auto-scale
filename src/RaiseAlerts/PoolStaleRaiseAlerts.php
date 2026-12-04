<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\Event\PoolStaleAlert;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\PoolHealth;
use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;

/** Raises a PoolStaleAlert when the supervisor of a pool stopped updating it. */
final class PoolStaleRaiseAlerts implements RaiseAlerts
{
    public function __construct(private readonly PoolControlFactory $poolControlFactory)
    {
    }

    /** @return list<PoolStaleAlert> */
    public function __invoke(SupervisorPoolConfig $poolConfig): iterable
    {
        $poolControl = $this->poolControlFactory->createForActor($poolConfig->name());
        if (!PoolHealth::isStale($poolControl, $poolControl->getPoolConfig() ?? $poolConfig->poolConfig())) {
            return [];
        }

        return [new PoolStaleAlert($poolConfig->name(), $poolControl->getLastUpdateTime(), $poolControl->getHost())];
    }
}
