<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\ProcessManager;

/** How a worker process ended: logged when the supervisor has to restart a worker that died. */
final class TerminationDetails
{
    public function __construct(
        public readonly ?int $exitCode = null,
        public readonly ?int $signal = null,
        public readonly ?float $lifetimeSeconds = null,
    ) {
    }

    /** @return array{exit_code: ?int, signal: ?int, lifetime_seconds: ?float} */
    public function toArray(): array
    {
        return [
            'exit_code' => $this->exitCode,
            'signal' => $this->signal,
            'lifetime_seconds' => $this->lifetimeSeconds,
        ];
    }
}
