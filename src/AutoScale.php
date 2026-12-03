<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleResponse;

/** Service responsible for determining the appropriate size of the pool based off of current state of pool and config */
interface AutoScale
{
    public function __invoke(AutoScaleRequest $req): AutoScaleResponse;
}
