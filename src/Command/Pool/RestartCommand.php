<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:pool:restart',
    description: 'Request a restart for the selected pools',
    aliases: ['krak:auto-scale:pool:restart'],
)]
final class RestartCommand extends PoolCommand
{
    protected function configure(): void
    {
        $this->addPoolArgument('The names of the pools to perform a restart');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $poolNames = $this->getPoolNames($input);
        foreach ($poolNames as $poolName) {
            $control = $this->poolControlFactory->createForActor($poolName);
            $output->writeln("<info>Restarting Pool: {$poolName}</info>");
            $control->restart();
        }

        return 0;
    }
}
