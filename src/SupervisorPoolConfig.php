<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

/**
 * Wrapper of the pool config used by the supervisor and setup of the system.
 * We don't want to include receivers as part of the pool config because pool config is only
 * used by workers (which don't care about receivers) and by UI actors which shouldn't be modifying the
 * receivers.
 */
final class SupervisorPoolConfig
{
    /** @param list<string> $receiverIds */
    public function __construct(
        private readonly string $name,
        private readonly PoolConfig $poolConfig,
        private readonly array $receiverIds,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function poolConfig(): PoolConfig
    {
        return $this->poolConfig;
    }

    /** @return list<string> */
    public function receiverIds(): array
    {
        return $this->receiverIds;
    }
}
