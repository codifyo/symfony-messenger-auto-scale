<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

enum PoolStatus: string
{
    case Running = 'running';
    case Stopped = 'stopped';
    case Paused = 'paused';
    case Stopping = 'stopping';
}
