<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

final class QueueSizeMessageRateAutoScale implements AutoScale
{
    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $expectedNumProcs = (int) ceil($req->sizeOfQueue() / $req->poolConfig()->messageRate());

        return new AutoScaleResponse($req->state(), $expectedNumProcs);
    }
}
