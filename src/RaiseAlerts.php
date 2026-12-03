<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

/** Takes the pool config and returns a yield-able set of event objects to be dispatched */
interface RaiseAlerts
{
    /** @return iterable<object> */
    public function __invoke(SupervisorPoolConfig $poolConfig): iterable;
}
