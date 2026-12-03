<?php

namespace Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\AggregatingReceiverMessageCount;
use Codifyo\SymfonyMessengerAutoScale\Event\PoolBackedUpAlert;
use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Psr\Container\ContainerInterface;

final class PoolBackedUpRaiseAlerts implements RaiseAlerts
{
    private $receiversById;

    public function __construct(ContainerInterface $receiversById) {
        $this->receiversById = $receiversById;
    }

    public function __invoke(SupervisorPoolConfig $poolConfig): iterable {
        $backedUpAlertThreshold = $poolConfig->poolConfig()->attributes()['backed_up_alert_threshold'] ?? null;
        if (!$backedUpAlertThreshold) {
            return [];
        }

        $getMessageCount = AggregatingReceiverMessageCount::createFromReceiverIds($poolConfig->receiverIds(), $this->receiversById);
        $total = $getMessageCount->getMessageCount();

        return $total > intval($backedUpAlertThreshold)
            ? [new PoolBackedUpAlert($poolConfig->name(), $backedUpAlertThreshold, $total)]
            : [];
    }
}
