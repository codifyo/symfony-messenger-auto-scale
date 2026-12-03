<?php

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

final class QueueSizeMessageRateAutoScale implements AutoScale
{
    public function __invoke(AutoScaleRequest $req): AutoScaleResponse {
        $expectedNumProcs = ceil($req->sizeOfQueue() / $req->poolConfig()->messageRate());
        return new AutoScaleResponse($req->state(), $expectedNumProcs);
    }
}
