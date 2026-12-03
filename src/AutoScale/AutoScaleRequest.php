<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;

/**
 * @phpstan-type AutoScaleState array<string, mixed>
 */
final class AutoScaleRequest
{
    /** @param AutoScaleState|null $state */
    public function __construct(
        private readonly ?array $state,
        private readonly ?int $timeSinceLastCall,
        private readonly int $numProcs,
        private readonly int $sizeOfQueue,
        private readonly PoolConfig $poolConfig,
    ) {
    }

    /** @return AutoScaleState|null */
    public function state(): ?array
    {
        return $this->state;
    }

    public function timeSinceLastCall(): ?int
    {
        return $this->timeSinceLastCall;
    }

    public function numProcs(): int
    {
        return $this->numProcs;
    }

    public function sizeOfQueue(): int
    {
        return $this->sizeOfQueue;
    }

    public function poolConfig(): PoolConfig
    {
        return $this->poolConfig;
    }
}
