<?php

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Psr\Cache\CacheItemPoolInterface;

final class CachePoolControlFactory implements PoolControlFactory
{
    private CacheItemPoolInterface $cache;
    private string $additionalKeyPrefix;

    public function __construct(CacheItemPoolInterface $cache, string $additionalKeyPrefix = '') {
        $this->cache = $cache;
        $this->additionalKeyPrefix = $additionalKeyPrefix;
    }

    public function createForWorker(string $poolName): WorkerPoolControl {
        return new CachePoolControl($this->cache, $this->additionalKeyPrefix.$poolName);
    }

    public function createForActor(string $poolName): ActorPoolControl {
        return new CachePoolControl($this->cache, $this->additionalKeyPrefix.$poolName);
    }
}
