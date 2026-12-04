<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tells whether a worker of this machine/container is handling a message, e.g. in a Kubernetes preStop hook or before
 * stopping a container. Exit code: 0 safe to stop, 1 busy, 2 unknown (treat it as busy).
 */
#[AsCommand(
    name: 'messenger-auto-scale:drain-status',
    description: 'Tell whether a worker of this machine or container is handling a message (exit code 0: safe to stop, 1: busy, 2: unknown).',
)]
final class DrainStatusCommand extends Command
{
    public const SAFE_TO_STOP = 0;
    public const BUSY = 1;
    public const UNKNOWN = 2;

    public function __construct(private readonly BusyWorkerManager $busyWorkerManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Output the status as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $busyPids = $this->busyWorkerManager->busyPids();
            $error = null;
        } catch (\Throwable $exception) {
            $busyPids = [];
            $error = $exception->getMessage();
        }

        $status = match (true) {
            null !== $error => self::UNKNOWN,
            [] !== $busyPids => self::BUSY,
            default => self::SAFE_TO_STOP,
        };

        if ($input->getOption('json')) {
            $output->writeln(json_encode([
                'safe_to_stop' => self::SAFE_TO_STOP === $status,
                'busy_workers' => \count($busyPids),
                'busy_pids' => $busyPids,
                'error' => $error,
            ], \JSON_THROW_ON_ERROR));

            return $status;
        }

        $output->writeln(match ($status) {
            self::SAFE_TO_STOP => '<info>Safe to stop: no worker is handling a message.</info>',
            self::BUSY => \sprintf('<comment>Busy: %d worker(s) handling a message (pids: %s).</comment>', \count($busyPids), implode(', ', $busyPids)),
            default => \sprintf('<error>Unknown: %s</error>', $error),
        });

        return $status;
    }
}
