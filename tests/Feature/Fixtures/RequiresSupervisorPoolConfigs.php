<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;

final class RequiresSupervisorPoolConfigs
{
    public $poolConfigs;
    public $receiverToPoolMapping;

    /** @param SupervisorPoolConfig[] $poolConfigs */
    public function __construct(array $poolConfigs, array $receiverToPoolMapping) {
        $this->poolConfigs = $poolConfigs;
        $this->receiverToPoolMapping = $receiverToPoolMapping;
    }
}
