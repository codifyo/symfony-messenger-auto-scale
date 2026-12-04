<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/** Clips the number of workers computed by the wrapped scaler to the min/max bounds. */
final class MinMaxClipAutoScale implements AutoScale
{
    /**
     * @param int|null $minProcs null to use the min_procs of the pool config
     * @param int|null $maxProcs null to use the max_procs of the pool config
     */
    public function __construct(
        private readonly AutoScale $autoScale,
        private readonly ?int $minProcs = null,
        private readonly ?int $maxProcs = null,
    ) {
    }

    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $resp = ($this->autoScale)($req);
        $minProcs = $this->minProcs ?? $req->poolConfig()->minProcs();
        $maxProcs = $this->maxProcs ?? $req->poolConfig()->maxProcs();

        // A missing bound (null) means "no limit".
        $expectedNumProcs = $resp->expectedNumProcs();
        if (null !== $minProcs) {
            $expectedNumProcs = max($expectedNumProcs, $minProcs);
        }
        if (null !== $maxProcs) {
            $expectedNumProcs = min($expectedNumProcs, $maxProcs);
        }

        return $resp->withExpectedNumProcs($expectedNumProcs);
    }
}
