<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/**
 * Incremental scaling, one worker at a time:
 * - one more worker while the queues hold more messages than the overflow threshold,
 * - one less worker when the queues are empty,
 * - otherwise, no change.
 *
 * The overflow threshold is "allow_queued" when set (> 0), else "allow_queued_per_worker" × the current number of
 * workers.
 */
final class QueueUnhandledAutoScale implements AutoScale
{
    public function __construct(
        private readonly int $allowQueued = 0,
        private readonly int $allowQueuedPerWorker = 0,
    ) {
    }

    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $numProcs = $req->numProcs();
        $sizeOfQueue = $req->sizeOfQueue();
        $overflowThreshold = $this->allowQueued > 0 ? $this->allowQueued : $this->allowQueuedPerWorker * $numProcs;

        $expectedNumProcs = match (true) {
            $sizeOfQueue > $overflowThreshold => $numProcs + 1,
            0 === $sizeOfQueue => max(0, $numProcs - 1),
            default => $numProcs,
        };

        return new AutoScaleResponse($req->state(), $expectedNumProcs);
    }
}
