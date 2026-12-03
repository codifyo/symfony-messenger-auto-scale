<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\PoolControl\ActorPoolControl;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\WorkerPoolControl;

interface PoolControlFactory
{
    public function createForWorker(string $poolName): WorkerPoolControl;

    public function createForActor(string $poolName): ActorPoolControl;
}
