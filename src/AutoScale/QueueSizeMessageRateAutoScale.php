<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/** Proportional scaling: one worker per "message rate" messages in the queues. */
final class QueueSizeMessageRateAutoScale implements AutoScale
{
    /** @param int|null $messageRate messages per worker, null to use the message rate of the pool config */
    public function __construct(private readonly ?int $messageRate = null)
    {
    }

    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $messageRate = max(1, $this->messageRate ?? $req->poolConfig()->messageRate());
        $expectedNumProcs = (int) ceil($req->sizeOfQueue() / $messageRate);

        return new AutoScaleResponse($req->state(), $expectedNumProcs);
    }
}
