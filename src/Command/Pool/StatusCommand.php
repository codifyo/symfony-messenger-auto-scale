<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControl\PoolHealth;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'messenger-auto-scale:pool:status',
    description: 'Show the status of the selected pool (or all if no pool name is given).',
    aliases: ['krak:auto-scale:pool:status'],
)]
final class StatusCommand extends PoolCommand
{
    protected function configure(): void
    {
        $this->addPoolArgument('The names of the pools to display the status')
            ->addOption('poll', 'p', InputOption::VALUE_NONE, 'Poll the pool control indefinitely at an interval')
            ->addOption('poll-interval', 'i', InputOption::VALUE_REQUIRED, 'The interval to poll at, defaults to 5 seconds', 5);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $poolNames = $this->getPoolNames($input);
        $shouldPoll = $input->getOption('poll');
        $pollInterval = $input->getOption('poll-interval');
        $pollInterval = is_numeric($pollInterval) ? max(1, (int) $pollInterval) : 5;

        if (!$shouldPoll) {
            $this->printPools($output, $poolNames);

            return 0;
        }

        while (true) { // @phpstan-ignore while.alwaysTrue (polls until the command is interrupted)
            $this->printPools($output, $poolNames);
            sleep($pollInterval);
        }
    }

    /** @param list<string> $poolNames */
    private function printPools(OutputInterface $output, array $poolNames): void
    {
        $table = new Table($output);
        $table->setHeaders(['Pool', 'Size of Queues', 'Num Workers', 'Status', 'Should Stop', 'Host', 'Last Update', 'Config']);
        $now = microtime(true);
        foreach ($poolNames as $poolName) {
            $poolControl = $this->poolControlFactory->createForActor($poolName);
            $status = $poolControl->getStatus()->value;
            // The supervisor did not update the pool for several heartbeats: it is probably gone.
            if (PoolHealth::isStale($poolControl, $poolControl->getPoolConfig() ?? $this->poolConfigs[$poolName] ?? new PoolConfig(), $now)) {
                $status .= ' (stale)';
            }
            $table->addRow([$poolName, $poolControl->getSizeOfQueues(), $poolControl->getNumWorkers(), $status, $poolControl->shouldStop(), $poolControl->getHost() ?? '', self::formatAge($poolControl->getLastUpdateTime(), $now), $this->encodePoolConfig($poolControl->getPoolConfig())]);
        }
        $table->render();
    }

    private static function formatAge(?float $time, float $now): string
    {
        if (null === $time) {
            return 'never';
        }

        $seconds = max(0, (int) round($now - $time));

        return match (true) {
            $seconds < 120 => $seconds.'s ago',
            $seconds < 7200 => intdiv($seconds, 60).'min ago',
            default => intdiv($seconds, 3600).'h ago',
        };
    }

    private function encodePoolConfig(?PoolConfig $poolConfig): string
    {
        return json_encode($poolConfig, \JSON_THROW_ON_ERROR);
    }
}
