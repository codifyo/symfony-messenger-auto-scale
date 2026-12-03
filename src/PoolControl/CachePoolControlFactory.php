<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Psr\Cache\CacheItemPoolInterface;

final class CachePoolControlFactory implements PoolControlFactory
{
    public function __construct(private readonly CacheItemPoolInterface $cache, private readonly string $additionalKeyPrefix = '')
    {
    }

    public function createForWorker(string $poolName): WorkerPoolControl
    {
        return new CachePoolControl($this->cache, $this->additionalKeyPrefix.$poolName);
    }

    public function createForActor(string $poolName): ActorPoolControl
    {
        return new CachePoolControl($this->cache, $this->additionalKeyPrefix.$poolName);
    }
}
