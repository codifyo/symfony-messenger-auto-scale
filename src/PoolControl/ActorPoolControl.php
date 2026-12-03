<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl;

/**
 * Access to the PoolControl from an external actor who can
 * monitor and request changes to the state of the pool.
 */
interface ActorPoolControl extends PoolControl
{
    public function updatePoolConfig(?PoolConfig $poolConfig): void;

    public function restart(): void;

    public function pause(): void;

    public function resume(): void;
}
