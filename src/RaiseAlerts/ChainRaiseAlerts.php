<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;

use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;

final class ChainRaiseAlerts implements RaiseAlerts
{
    /** @param iterable<RaiseAlerts> $raiseAlerts */
    public function __construct(private readonly iterable $raiseAlerts)
    {
    }

    /** @return \Generator<object> */
    public function __invoke(SupervisorPoolConfig $poolConfig): iterable
    {
        foreach ($this->raiseAlerts as $raiseAlert) {
            yield from $raiseAlert($poolConfig);
        }
    }
}
