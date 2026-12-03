<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\MinMaxClipAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Entrypoint for managing worker pools.
 */
final class Supervisor
{
    public const SLEEP_TIME = 1;

    /** @var list<SupervisorPoolConfig> */
    private readonly array $supervisorPoolConfigs;
    private readonly AutoScale $autoScale;
    private readonly EventLogger $logger;
    private bool $shouldShutdown = false;

    /** @param list<SupervisorPoolConfig> $supervisorPoolConfigs */
    public function __construct(
        private readonly ProcessManagerFactory $processManagerFactory,
        private readonly PoolControlFactory $poolControlFactory,
        private readonly ContainerInterface $receiversById,
        array $supervisorPoolConfigs,
        ?AutoScale $autoScale = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->supervisorPoolConfigs = $this->assertUniquePoolNames($supervisorPoolConfigs);
        $this->autoScale = $autoScale ?? self::defaultAutoScale();
        $this->logger = new EventLogger($logger ?? new NullLogger());
    }

    public static function defaultAutoScale(): AutoScale
    {
        return new MinMaxClipAutoScale(new DebouncingAutoScale(new QueueSizeMessageRateAutoScale()));
    }

    public function run(): void
    {
        $this->registerPcntlSignalHandlers();

        $workerPools = $this->createWorkersFromPoolConfigs($this->supervisorPoolConfigs);
        $timeSinceLastCall = null;
        while (!$this->shouldShutdown) {
            foreach ($workerPools as $pool) {
                $pool->manage($timeSinceLastCall);
            }
            sleep(self::SLEEP_TIME);
            $timeSinceLastCall = self::SLEEP_TIME;
        }

        foreach ($workerPools as $pool) {
            $pool->stop();
        }
    }

    /**
     * @param list<SupervisorPoolConfig> $supervisorPoolConfigs
     *
     * @return list<SupervisorPoolConfig>
     */
    private function assertUniquePoolNames(array $supervisorPoolConfigs): array
    {
        $poolNames = array_map(static fn (SupervisorPoolConfig $config): string => $config->name(), $supervisorPoolConfigs);

        if (\count($poolNames) === \count(array_unique($poolNames))) {
            return $supervisorPoolConfigs;
        }

        throw new \RuntimeException('The pool names must be unique across all pool configurations.');
    }

    /**
     * @param list<SupervisorPoolConfig> $supervisorPoolConfigs
     *
     * @return list<WorkerPool<mixed>>
     */
    private function createWorkersFromPoolConfigs(array $supervisorPoolConfigs): array
    {
        return array_map(fn (SupervisorPoolConfig $config): WorkerPool => new WorkerPool(
            $config->name(),
            AggregatingReceiverMessageCount::createFromReceiverIds($config->receiverIds(), $this->receiversById),
            $this->poolControlFactory->createForWorker($config->name()),
            $this->processManagerFactory->createFromSupervisorPoolConfig($config),
            $this->autoScale,
            $this->logger,
            $config->poolConfig()
        ), $supervisorPoolConfigs);
    }

    private function registerPcntlSignalHandlers(): void
    {
        pcntl_async_signals(true);
        foreach ([\SIGTERM, \SIGINT] as $signal) {
            pcntl_signal($signal, function (): void {
                $this->shouldShutdown = true;
            });
        }
    }
}
