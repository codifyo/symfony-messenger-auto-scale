<?php

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolStatus;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Shares the state of a pool between processes through a PSR-6 cache pool
 * (the supervisor writes it, the console commands read it or request changes).
 */
final class CachePoolControl implements ActorPoolControl, WorkerPoolControl
{
    private const KEY_PREFIX = 'messenger_auto_scale_consumer_control_';

    private CacheItemPoolInterface $cache;
    private string $keyScope;

    public function __construct(CacheItemPoolInterface $cache, string $keyScope) {
        $this->cache = $cache;
        $this->keyScope = $keyScope;
    }

    public function getStatus(): PoolStatus {
        return $this->get('status', PoolStatus::stopped());
    }

    public function getNumWorkers(): int {
        return $this->get('num_workers', 0);
    }

    public function getSizeOfQueues(): ?int {
        return $this->get('size_of_queues', null);
    }

    public function getPoolConfig(): ?PoolConfig {
        return $this->get('pool_config', null);
    }

    public function shouldStop(): bool {
        return $this->get('should_stop', false) || $this->get('should_pause', false);
    }

    public function scaleWorkers(int $numWorkers): void {
        $this->set('num_workers', $numWorkers);
    }

    public function updatePoolConfig(?PoolConfig $poolConfig): void {
        $this->set('pool_config', $poolConfig);
    }

    public function restart(): void {
        $this->set('should_stop', true);
    }

    public function pause(): void {
        $this->set('should_pause', true);
    }

    public function resume(): void {
        $this->set('should_pause', false);
    }

    public function updateStatus(PoolStatus $poolStatus, ?int $sizeOfQueues = null): void {
        $this->set('status', $poolStatus, false);
        $this->set('should_stop', false, false);
        $this->set('size_of_queues', $sizeOfQueues, false);
        $this->cache->commit();
    }

    private function key(string $key): string {
        return self::KEY_PREFIX.$this->keyScope.'_'.$key;
    }

    /**
     * @template T
     * @param T $default
     * @return T
     */
    private function get(string $key, $default) {
        $item = $this->cache->getItem($this->key($key));

        return $item->isHit() ? $item->get() : $default;
    }

    /** @param mixed $value */
    private function set(string $key, $value, bool $commit = true): void {
        $item = $this->cache->getItem($this->key($key))->set($value);

        if ($commit) {
            $this->cache->save($item);
        } else {
            $this->cache->saveDeferred($item);
        }
    }
}
