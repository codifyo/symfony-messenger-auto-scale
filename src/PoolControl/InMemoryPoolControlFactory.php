<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;

final class InMemoryPoolControlFactory implements PoolControlFactory
{
    private ?InMemoryPoolControl $poolControl = null;

    public function createForWorker(string $poolName): WorkerPoolControl
    {
        return $this->poolControl ?: $this->poolControl = new InMemoryPoolControl();
    }

    public function createForActor(string $poolName): ActorPoolControl
    {
        return $this->poolControl ?: $this->poolControl = new InMemoryPoolControl();
    }
}
