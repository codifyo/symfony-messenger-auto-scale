<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerChainBuilder;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\MinMaxClipAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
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
        private readonly ?AutoScalerChainBuilder $autoScalerChainBuilder = null,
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
        $this->registerSignalHandlers();

        $workerPools = $this->createWorkersFromPoolConfigs($this->supervisorPoolConfigs);
        try {
            $timeSinceLastCall = null;
            while (!$this->shouldShutdown) {
                foreach ($workerPools as $pool) {
                    $pool->manage($timeSinceLastCall);
                }
                sleep(self::SLEEP_TIME);
                $timeSinceLastCall = self::SLEEP_TIME;
            }
        } finally {
            // Also when managing a pool failed (e.g. the transport or the cache is unreachable): never leave
            // orphan workers behind.
            $this->stopPools($workerPools);
        }
    }

    /** @param list<WorkerPool<mixed>> $workerPools */
    private function stopPools(array $workerPools): void
    {
        foreach ($workerPools as $pool) {
            try {
                $pool->stop();
            } catch (\Throwable $exception) {
                $this->logger->log(LogLevel::ERROR, 'An error occurred while stopping a worker pool: '.$exception->getMessage(), [
                    'messenger_auto_scale_event' => 'supervisor_stop_error',
                    'exception' => $exception,
                ]);
            }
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

    /** The "scalers" chain of the pool when configured, else the default scaler. */
    private function createAutoScale(SupervisorPoolConfig $config): AutoScale
    {
        $scalers = $config->poolConfig()->scalers();
        if (null === $scalers) {
            return $this->autoScale;
        }

        if (null === $this->autoScalerChainBuilder) {
            throw new \LogicException(\sprintf('The pool "%s" configures scalers: the supervisor needs an AutoScalerChainBuilder.', $config->name()));
        }

        return $this->autoScalerChainBuilder->build($scalers);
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
            $this->createAutoScale($config),
            $this->logger,
            $config->poolConfig()
        ), $supervisorPoolConfigs);
    }

    /**
     * Stop the workers gracefully when the supervisor is asked to stop:
     * - SIGTERM / SIGINT with the pcntl extension (Linux, macOS),
     * - Ctrl+C / Ctrl+Break on Windows.
     * Without them, the supervisor is killed by the signal and its workers keep running.
     */
    private function registerSignalHandlers(): void
    {
        if (\function_exists('pcntl_async_signals') && \function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([\SIGTERM, \SIGINT] as $signal) {
                pcntl_signal($signal, $this->requestShutdown(...));
            }

            return;
        }

        if ('Windows' === \PHP_OS_FAMILY && \function_exists('sapi_windows_set_ctrl_handler')) {
            sapi_windows_set_ctrl_handler($this->requestShutdown(...));

            return;
        }

        $this->logger->log(LogLevel::WARNING, 'The pcntl extension is not available: the workers will not be stopped gracefully when the supervisor receives SIGTERM or SIGINT. Install ext-pcntl to handle them.', [
            'messenger_auto_scale_event' => 'supervisor_no_signal_handler',
        ]);
    }

    private function requestShutdown(): void
    {
        $this->shouldShutdown = true;
    }
}
