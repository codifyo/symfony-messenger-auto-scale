<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Event;

final class PoolBackedUpAlert
{
    public function __construct(private readonly string $poolName, private readonly int $thresholdLimit, private readonly int $currentNumberOfMessages)
    {
    }

    public function poolName(): string
    {
        return $this->poolName;
    }

    public function thresholdLimit(): int
    {
        return $this->thresholdLimit;
    }

    public function currentNumberOfMessages(): int
    {
        return $this->currentNumberOfMessages;
    }
}
