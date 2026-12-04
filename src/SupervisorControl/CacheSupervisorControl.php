<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\SupervisorControl;

use Psr\Cache\CacheItemPoolInterface;

/** Shutdown requests stored in a PSR-6 cache pool (the same one as the state of the pools). */
final class CacheSupervisorControl implements SupervisorControl
{
    private const KEY = 'messenger_auto_scale_supervisor_shutdown_requested_at';

    /** @param \Closure(): float|null $clock */
    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly ?\Closure $clock = null,
    ) {
    }

    public function requestShutdown(?string $host = null): void
    {
        $item = $this->cache->getItem($this->key($host));
        $this->cache->save($item->set($this->now()));
    }

    public function isShutdownRequested(string $host, float $since): bool
    {
        foreach ([null, $host] as $scope) {
            $requestedAt = $this->cache->getItem($this->key($scope))->get();
            if ((\is_float($requestedAt) || \is_int($requestedAt)) && $requestedAt > $since) {
                return true;
            }
        }

        return false;
    }

    private function key(?string $host): string
    {
        // PSR-6 keys: letters, digits, "_" and "." only.
        return null === $host ? self::KEY : self::KEY.'.'.preg_replace('/[^A-Za-z0-9_.]/', '_', $host);
    }

    private function now(): float
    {
        return null !== $this->clock ? ($this->clock)() : microtime(true);
    }
}
