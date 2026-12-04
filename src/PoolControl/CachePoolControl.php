<?php

declare(strict_types=1);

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

    public function __construct(private readonly CacheItemPoolInterface $cache, private readonly string $keyScope)
    {
    }

    public function getStatus(): PoolStatus
    {
        $status = $this->get('status');

        return $status instanceof PoolStatus ? $status : PoolStatus::Stopped;
    }

    public function getNumWorkers(): int
    {
        $numWorkers = $this->get('num_workers');

        return \is_int($numWorkers) ? $numWorkers : 0;
    }

    public function getSizeOfQueues(): ?int
    {
        $sizeOfQueues = $this->get('size_of_queues');

        return \is_int($sizeOfQueues) ? $sizeOfQueues : null;
    }

    public function getPoolConfig(): ?PoolConfig
    {
        $poolConfig = $this->get('pool_config');

        return $poolConfig instanceof PoolConfig ? $poolConfig : null;
    }

    public function getHost(): ?string
    {
        $host = $this->get('host');

        return \is_string($host) ? $host : null;
    }

    public function getLastUpdateTime(): ?float
    {
        $updatedAt = $this->get('updated_at');

        return \is_float($updatedAt) || \is_int($updatedAt) ? (float) $updatedAt : null;
    }

    public function getCrashStreak(): int
    {
        $crashStreak = $this->get('crash_streak');

        return \is_int($crashStreak) ? $crashStreak : 0;
    }

    public function updateCrashStreak(int $crashStreak): void
    {
        $this->set('crash_streak', $crashStreak);
    }

    public function shouldStop(): bool
    {
        return true === $this->get('should_stop') || true === $this->get('should_pause');
    }

    public function scaleWorkers(int $numWorkers): void
    {
        $this->set('num_workers', $numWorkers);
    }

    public function updatePoolConfig(?PoolConfig $poolConfig): void
    {
        $this->set('pool_config', $poolConfig);
    }

    public function restart(): void
    {
        $this->set('should_stop', true);
    }

    public function pause(): void
    {
        $this->set('should_pause', true);
    }

    public function resume(): void
    {
        $this->set('should_pause', false);
    }

    public function updateStatus(PoolStatus $poolStatus, ?int $sizeOfQueues = null): void
    {
        $this->set('status', $poolStatus, false);
        $this->set('should_stop', false, false);
        $this->set('size_of_queues', $sizeOfQueues, false);
        $this->set('host', (string) gethostname(), false);
        $this->set('updated_at', microtime(true), false);
        $this->cache->commit();
    }

    private function key(string $key): string
    {
        return self::KEY_PREFIX.$this->keyScope.'_'.$key;
    }

    /** @return mixed the cached value, null when missing (the getters validate its type) */
    private function get(string $key): mixed
    {
        $item = $this->cache->getItem($this->key($key));

        return $item->isHit() ? $item->get() : null;
    }

    private function set(string $key, int|float|string|PoolConfig|bool|PoolStatus|null $value, bool $commit = true): void
    {
        $item = $this->cache->getItem($this->key($key))->set($value);

        if ($commit) {
            $this->cache->save($item);
        } else {
            $this->cache->saveDeferred($item);
        }
    }
}
