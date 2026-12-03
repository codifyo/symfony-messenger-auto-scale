<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;

/** Exposes the arrays built by the bundle from the configuration. */
final class RequiresSupervisorPoolConfigs
{
    /**
     * @param list<SupervisorPoolConfig> $poolConfigs
     * @param array<string, string>      $receiverToPoolMapping
     */
    public function __construct(
        public readonly array $poolConfigs,
        public readonly array $receiverToPoolMapping,
    ) {
    }
}
