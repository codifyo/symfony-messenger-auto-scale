<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\AggregatingReceiverMessageCount;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolNotConsumingAlert;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\PoolHealth;
use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Psr\Container\ContainerInterface;

/** Raises a PoolNotConsumingAlert when messages wait while the pool is not running (or its supervisor is gone). */
final class PoolNotConsumingRaiseAlerts implements RaiseAlerts
{
    public function __construct(
        private readonly PoolControlFactory $poolControlFactory,
        private readonly ContainerInterface $receiversById,
    ) {
    }

    /** @return list<PoolNotConsumingAlert> */
    public function __invoke(SupervisorPoolConfig $poolConfig): iterable
    {
        $poolControl = $this->poolControlFactory->createForActor($poolConfig->name());
        $status = $poolControl->getStatus();
        $stale = PoolHealth::isStale($poolControl, $poolControl->getPoolConfig() ?? $poolConfig->poolConfig());
        if (PoolStatus::Running === $status && !$stale) {
            return [];
        }

        $pendingMessages = AggregatingReceiverMessageCount::createFromReceiverIds($poolConfig->receiverIds(), $this->receiversById)->getMessageCount();
        if (0 === $pendingMessages) {
            return [];
        }

        return [new PoolNotConsumingAlert($poolConfig->name(), $pendingMessages, $status, $stale, $poolControl->shouldStop())];
    }
}
