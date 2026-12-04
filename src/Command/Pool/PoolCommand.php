<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command\Pool;

use Codifyo\SymfonyMessengerAutoScale\Command\DeprecatedAliasTrait;
use Codifyo\SymfonyMessengerAutoScale\PoolConfig;
use Codifyo\SymfonyMessengerAutoScale\PoolControlFactory;
use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

abstract class PoolCommand extends Command
{
    use DeprecatedAliasTrait;

    /** @var list<string> */
    protected readonly array $poolNames;

    /** @var array<string, PoolConfig> configuration of the pools, by name */
    protected readonly array $poolConfigs;

    /** @param list<SupervisorPoolConfig> $supervisorPoolConfigs */
    public function __construct(protected readonly PoolControlFactory $poolControlFactory, array $supervisorPoolConfigs)
    {
        $this->poolNames = array_map(static fn (SupervisorPoolConfig $config): string => $config->name(), $supervisorPoolConfigs);
        $poolConfigs = [];
        foreach ($supervisorPoolConfigs as $supervisorPoolConfig) {
            $poolConfigs[$supervisorPoolConfig->name()] = $supervisorPoolConfig->poolConfig();
        }
        $this->poolConfigs = $poolConfigs;

        parent::__construct();
    }

    /** @return list<string> the pools given as argument, or all the pools */
    protected function getPoolNames(InputInterface $input): array
    {
        $names = $input->getArgument('names');
        if (!\is_array($names) || [] === $names) {
            return $this->poolNames;
        }

        return array_values(array_map(static fn (mixed $name): string => \is_scalar($name) ? (string) $name : '', $names));
    }

    protected function addPoolArgument(string $description): static
    {
        return $this->addArgument('names', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, $description.', available options: '.implode(', ', $this->poolNames));
    }
}
