<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerChainBuilder;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\DebouncingAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\MinMaxClipAutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\QueueSizeMessageRateAutoScale;
use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Codifyo\SymfonyMessengerAutoScale\SupervisorControl\SupervisorControl;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

/**
 * Entrypoint for managing worker pools.
 */
final class Supervisor
{
    public const SLEEP_TIME = 1;

    /** Interval between two checks of the workers while the pools stop, in microseconds. */
    private const STOP_POLL_INTERVAL = 250_000;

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
        private readonly ?BusyWorkerManager $busyWorkerManager = null,
        private readonly ?SupervisorControl $supervisorControl = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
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

        $startedAt = microtime(true);
        $host = (string) gethostname();
        $workerPools = $this->createWorkersFromPoolConfigs($this->supervisorPoolConfigs);
        try {
            $timeSinceLastCall = null;
            while (!$this->shouldShutdown) {
                foreach ($workerPools as $pool) {
                    $pool->manage($timeSinceLastCall);
                }
                sleep(self::SLEEP_TIME);
                $timeSinceLastCall = self::SLEEP_TIME;

                if ($this->supervisorControl?->isShutdownRequested($host, $startedAt)) {
                    $this->logger->log(LogLevel::INFO, 'Shutdown requested by the messenger-auto-scale:shutdown command.', [
                        'messenger_auto_scale_event' => 'supervisor_shutdown_requested',
                    ]);
                    $this->shouldShutdown = true;
                }
            }
        } finally {
            // Also when managing a pool failed (e.g. the transport or the cache is unreachable): never leave
            // orphan workers behind.
            $this->stopPools($workerPools);
        }
    }

    /**
     * Stops the pools in two phases: first every worker of every pool is asked to stop, then the supervisor waits
     * for them. All the pools share the same start time, so that their stop deadlines overlap instead of adding up.
     *
     * @param list<WorkerPool<mixed>> $workerPools
     */
    private function stopPools(array $workerPools): void
    {
        $startedAt = microtime(true);
        foreach ($workerPools as $pool) {
            $this->guard(static fn () => $pool->beginStop($startedAt));
        }

        $pendingPools = $workerPools;
        while ([] !== $pendingPools) {
            foreach ($pendingPools as $index => $pool) {
                if ($this->guard(static fn (): bool => $pool->awaitStopped()) ?? true) {
                    unset($pendingPools[$index]);
                }
            }
            if ([] !== $pendingPools) {
                usleep(self::STOP_POLL_INTERVAL);
            }
        }
    }

    /**
     * Runs a stop step of a pool, logging its error instead of throwing: an error must not prevent the other pools
     * from stopping.
     *
     * @template T
     *
     * @param \Closure(): T $step
     *
     * @return T|null null when the step failed
     */
    private function guard(\Closure $step): mixed
    {
        try {
            return $step();
        } catch (\Throwable $exception) {
            $this->logger->log(LogLevel::ERROR, 'An error occurred while stopping a worker pool: '.$exception->getMessage(), [
                'messenger_auto_scale_event' => 'supervisor_stop_error',
                'exception' => $exception,
            ]);

            return null;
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
            $this->createMessageCount($config),
            $this->poolControlFactory->createForWorker($config->name()),
            $this->processManagerFactory->createFromSupervisorPoolConfig($config),
            $this->createAutoScale($config),
            $this->logger,
            $config->poolConfig(),
            $this->busyWorkerManager,
            null,
            $this->eventDispatcher,
        ), $supervisorPoolConfigs);
    }

    private function createMessageCount(SupervisorPoolConfig $config): AggregatingReceiverMessageCount
    {
        $messageCount = AggregatingReceiverMessageCount::createFromReceiverIds($config->receiverIds(), $this->receiversById);
        if (!$messageCount->canCountMessages()) {
            $this->logger->log(LogLevel::WARNING, \sprintf('None of the receivers of the pool "%s" (%s) can count its messages: the pool always sees empty queues and never runs more workers than its min_procs.', $config->name(), implode(', ', $config->receiverIds())), [
                'messenger_auto_scale_event' => 'pool_uncountable_receivers',
                'pool' => $config->name(),
            ]);
        }

        return $messageCount;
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
