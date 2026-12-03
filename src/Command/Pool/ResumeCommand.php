<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:pool:resume',
    description: 'Request a resume for the selected pools',
    aliases: ['krak:auto-scale:pool:resume'],
)]
final class ResumeCommand extends PoolCommand
{
    protected function configure(): void
    {
        $this->addPoolArgument('The names of the pools to perform a resume');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $poolNames = $this->getPoolNames($input);
        foreach ($poolNames as $poolName) {
            $control = $this->poolControlFactory->createForActor($poolName);
            $output->writeln("<info>Resuming Pool: {$poolName}</info>");
            $control->resume();
        }

        return 0;
    }
}
