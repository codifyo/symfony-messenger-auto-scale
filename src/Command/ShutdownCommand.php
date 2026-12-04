<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Codifyo\SymfonyMessengerAutoScale\SupervisorControl\SupervisorControl;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:shutdown',
    description: 'Ask the running supervisors to stop their workers gracefully and exit.',
)]
final class ShutdownCommand extends Command
{
    public function __construct(private readonly SupervisorControl $supervisorControl)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Only stop the supervisors running on this host (hostname, see messenger-auto-scale:pool:status)')
            ->setHelp(<<<'HELP'
                The supervisors sharing the cache of the pools (pool_control_cache option) stop within a second: their
                workers finish the message they are handling (until the stop_deadline of their pool), then the
                supervisors exit. Supervisors started after the request are not affected.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $host = $input->getOption('host');
        $host = \is_string($host) && '' !== $host ? $host : null;

        $this->supervisorControl->requestShutdown($host);
        $output->writeln(null === $host
            ? '<info>Shutdown requested to all the supervisors.</info>'
            : \sprintf('<info>Shutdown requested to the supervisors of the host "%s".</info>', $host));

        return Command::SUCCESS;
    }
}
