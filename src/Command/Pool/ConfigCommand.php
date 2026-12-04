<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows or changes the configuration of pools while the supervisors run (e.g. to absorb a peak without deploying).
 * The overrides are stored in the shared pool control: they apply within a second and until they are reset.
 */
#[AsCommand(
    name: 'messenger-auto-scale:pool:config',
    description: 'Show or change the configuration of the selected pools while they run.',
)]
final class ConfigCommand extends PoolCommand
{
    /** Option name => whether "none" (no limit) is allowed. */
    private const OPTIONS = [
        'min-procs' => true,
        'max-procs' => true,
        'message-rate' => false,
        'scale-up-threshold' => false,
        'scale-down-threshold' => false,
    ];

    protected function configure(): void
    {
        $this->addPoolArgument('The names of the pools to show or change')
            ->addOption('min-procs', null, InputOption::VALUE_REQUIRED, 'Minimum number of workers ("none" for no minimum)')
            ->addOption('max-procs', null, InputOption::VALUE_REQUIRED, 'Maximum number of workers ("none" for no maximum)')
            ->addOption('message-rate', null, InputOption::VALUE_REQUIRED, 'Messages per worker')
            ->addOption('scale-up-threshold', null, InputOption::VALUE_REQUIRED, 'Seconds a scale up must be needed before it is applied')
            ->addOption('scale-down-threshold', null, InputOption::VALUE_REQUIRED, 'Seconds a scale down must be needed before it is applied')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Remove the overrides: back to the configuration of the application')
            ->setHelp(<<<'HELP'
                Without option, shows the configuration of the pools. With options, overrides it in the shared pool
                control: the supervisors apply it within a second, and it is kept (also across their restarts) until
                <info>--reset</info>.

                The values apply to the default scaler. For a pool with a <info>scalers</info> chain, they only apply to the
                options its scalers leave unset.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $changes = $this->readChanges($input);
        $reset = (bool) $input->getOption('reset');
        if ($reset && [] !== $changes) {
            throw new InvalidOptionException('The --reset option cannot be combined with other options.');
        }

        $table = new Table($output);
        $table->setHeaders(['Pool', 'Min Procs', 'Max Procs', 'Message Rate', 'Scale Up Threshold', 'Scale Down Threshold', 'Overridden']);
        foreach ($this->getPoolNames($input) as $poolName) {
            $control = $this->poolControlFactory->createForActor($poolName);
            $defaultConfig = $this->poolConfigs[$poolName] ?? new PoolConfig();

            if ($reset) {
                $control->updatePoolConfig(null);
            } elseif ([] !== $changes) {
                $poolConfig = $control->getPoolConfig() ?? $defaultConfig;
                foreach ($changes as $option => $value) {
                    $poolConfig = self::apply($poolConfig, $option, $value);
                }
                $control->updatePoolConfig($poolConfig);
                if (null !== $defaultConfig->scalers()) {
                    $output->writeln(\sprintf('<comment>The pool "%s" uses a scalers chain: the new values only apply to the options its scalers leave unset.</comment>', $poolName));
                }
            }

            $override = $control->getPoolConfig();
            $poolConfig = $override ?? $defaultConfig;
            $table->addRow([
                $poolName,
                self::formatLimit($poolConfig->minProcs()),
                self::formatLimit($poolConfig->maxProcs()),
                $poolConfig->messageRate(),
                $poolConfig->scaleUpThresholdSeconds().'s',
                $poolConfig->scaleDownThresholdSeconds().'s',
                null !== $override ? 'yes' : 'no',
            ]);
        }
        $table->render();

        return self::SUCCESS;
    }

    /** @return array<string, int|null> option name => new value */
    private function readChanges(InputInterface $input): array
    {
        $changes = [];
        foreach (self::OPTIONS as $option => $allowsNone) {
            $value = $input->getOption($option);
            if (null === $value) {
                continue;
            }

            if ($allowsNone && 'none' === $value) {
                $changes[$option] = null;
                continue;
            }

            if (!\is_string($value) || !ctype_digit($value) || ('message-rate' === $option && 0 === (int) $value)) {
                throw new InvalidOptionException(\sprintf('The --%s option must be a %s integer%s, "%s" given.', $option, 'message-rate' === $option ? 'positive' : 'non-negative', $allowsNone ? ' or "none"' : '', \is_scalar($value) ? (string) $value : get_debug_type($value)));
            }
            $changes[$option] = (int) $value;
        }

        return $changes;
    }

    private static function apply(PoolConfig $poolConfig, string $option, ?int $value): PoolConfig
    {
        return match ($option) {
            'min-procs' => $poolConfig->withMinProcs($value),
            'max-procs' => $poolConfig->withMaxProcs($value),
            'message-rate' => $poolConfig->withMessageRate($value ?? 1),
            'scale-up-threshold' => $poolConfig->withScaleUpThresholdSeconds($value ?? 0),
            default => $poolConfig->withScaleDownThresholdSeconds($value ?? 0),
        };
    }

    private static function formatLimit(?int $limit): string
    {
        return null === $limit ? 'none' : (string) $limit;
    }
}
