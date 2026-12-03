<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Codifyo\SymfonyMessengerAutoScale\Supervisor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ConsumeCommand extends Command
{
    public function __construct(private readonly Supervisor $supervisor)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('krak:auto-scale:consume')
            ->setDescription('Start the supervisor to manage the worker consumers.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Starting Supervisor.</info>');
        $this->supervisor->run();

        return 0;
    }
}
