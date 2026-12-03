<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

final class MinMaxClipAutoScale implements AutoScale
{
    public function __construct(private readonly AutoScale $autoScale)
    {
    }

    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $resp = ($this->autoScale)($req);
        $poolConfig = $req->poolConfig();

        // A missing bound (null) means "no limit".
        $expectedNumProcs = $resp->expectedNumProcs();
        if (null !== $poolConfig->minProcs()) {
            $expectedNumProcs = max($expectedNumProcs, $poolConfig->minProcs());
        }
        if (null !== $poolConfig->maxProcs()) {
            $expectedNumProcs = min($expectedNumProcs, $poolConfig->maxProcs());
        }

        return $resp->withExpectedNumProcs($expectedNumProcs);
    }
}
