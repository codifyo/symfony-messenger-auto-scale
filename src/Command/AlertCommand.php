<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Codifyo\SymfonyMessengerAutoScale\RaiseAlerts;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:alert',
    description: 'Raise any of the configured alerts.',
    aliases: ['krak:auto-scale:alert'],
)]
final class AlertCommand extends Command
{
    use DeprecatedAliasTrait;

    /** @param list<SupervisorPoolConfig> $supervisorPoolConfigs */
    public function __construct(
        private readonly RaiseAlerts $raiseAlerts,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly array $supervisorPoolConfigs,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->supervisorPoolConfigs as $poolConfig) {
            foreach (($this->raiseAlerts)($poolConfig) as $event) {
                $this->eventDispatcher->dispatch($event);
            }
        }

        return 0;
    }
}
