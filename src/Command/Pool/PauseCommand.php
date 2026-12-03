<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:pool:pause',
    description: 'Request a pause for the selected pools',
    aliases: ['krak:auto-scale:pool:pause'],
)]
final class PauseCommand extends PoolCommand
{
    protected function configure(): void
    {
        $this->addPoolArgument('The names of the pools to perform a pause');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $poolNames = $this->getPoolNames($input);
        foreach ($poolNames as $poolName) {
            $control = $this->poolControlFactory->createForActor($poolName);
            $output->writeln("<info>Pausing Pool: {$poolName}</info>");
            $control->pause();
        }

        return 0;
    }
}
