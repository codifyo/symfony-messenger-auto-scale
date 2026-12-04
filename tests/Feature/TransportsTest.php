<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AggregatingReceiverMessageCount;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\CatalogMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\HandledMessageLog;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\SalesMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\RequiresSupervisorPoolConfigs;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestConnectionRegistry;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Process\Process;

/**
 * End to end, on each transport: the supervisor counts the pending messages and its workers consume them.
 *
 * A transport whose extension, package or server is missing is skipped, unless it is listed in the
 * MESSENGER_AUTO_SCALE_TEST_REQUIRE_TRANSPORTS environment variable (e.g. "redis,doctrine"): the CI lists the
 * transports it provides, so that they cannot be skipped silently.
 */
final class TransportsTest extends TestCase
{
    private const REQUIRE_TRANSPORTS_ENV = 'MESSENGER_AUTO_SCALE_TEST_REQUIRE_TRANSPORTS';
    private const AMQP_FACTORY = 'Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransportFactory';
    private const DOCTRINE_FACTORY = 'Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory';

    private ?TestKernel $kernel = null;
    private ?Process $supervisor = null;

    protected function tearDown(): void
    {
        $this->supervisor?->stop(30);
        $this->kernel?->shutdown();
    }

    /** @return iterable<string, array{string}> */
    public static function provideTransports(): iterable
    {
        yield 'redis' => ['redis'];
        yield 'doctrine' => ['doctrine'];
        yield 'amqp' => ['amqp'];
    }

    #[Test]
    #[DataProvider('provideTransports')]
    public function the_supervisor_counts_and_consumes_the_messages(string $transport): void
    {
        self::skipUnlessAvailable($transport);
        HandledMessageLog::reset();
        if ('doctrine' === $transport) {
            // A fresh database: the transport creates its table.
            @unlink(TestConnectionRegistry::databasePath());
        }

        $this->kernel = TestKernel::forTransport($transport);
        $this->kernel->boot();
        $this->clearState($transport);

        $bus = $this->service(MessageBusInterface::class, MessageBusInterface::class);
        $bus->dispatch(new CatalogMessage(1));
        $bus->dispatch(new SalesMessage(2));

        // Counted before any worker runs: "default" consumes catalog, "sales" consumes sales and sales_order.
        $messageCounts = $this->messageCountsByPool();
        foreach ($messageCounts as $poolName => $messageCount) {
            self::assertTrue($messageCount->canCountMessages(), \sprintf('The %s transport should count its messages.', $transport));
        }
        $countMessages = static fn (): array => array_map(static fn (AggregatingReceiverMessageCount $count): int => $count->getMessageCount(), $messageCounts);
        // RabbitMQ publishes asynchronously: the message count of a queue can lag behind for a moment.
        self::waitUntil(static fn (): bool => ['default' => 1, 'sales' => 2] === $countMessages());
        self::assertSame(['default' => 1, 'sales' => 2], $countMessages());

        $this->supervisor = new Process(
            [\PHP_BINARY, __DIR__.'/Fixtures/console', 'messenger-auto-scale:consume'],
            null,
            // Verbose output (logs of the supervisor on stderr) to explain a failure; the workers inherit the transport.
            ['SHELL_VERBOSITY' => '3', TestKernel::TRANSPORT_ENV => $transport],
        );
        $this->supervisor->setTimeout(null)->start();

        $consumed = self::waitUntil(static function () use ($messageCounts): bool {
            foreach ($messageCounts as $messageCount) {
                if (0 !== $messageCount->getMessageCount()) {
                    return false;
                }
            }

            // An empty queue only means the messages were fetched by the workers: wait for the handlers to finish.
            return \count(HandledMessageLog::read()) >= 5;
        });
        self::assertTrue($consumed, 'The messages were not consumed.'.$this->supervisorOutput());

        $handled = HandledMessageLog::read();
        sort($handled);
        self::assertSame(['catalog: 1', 'sales-order: 2', 'sales-order: 2', 'sales: 2', 'sales: 2'], $handled, $this->supervisorOutput());
    }

    private static function skipUnlessAvailable(string $transport): void
    {
        $missing = match ($transport) {
            'redis' => match (true) {
                !class_exists(\Redis::class) => 'ext-redis',
                !self::canConnect(self::env('REDIS_HOST') ?? 'localhost', 6379) => 'a Redis server',
                default => null,
            },
            'doctrine' => match (true) {
                !\extension_loaded('pdo_sqlite') => 'ext-pdo_sqlite',
                !class_exists(self::DOCTRINE_FACTORY) => 'symfony/doctrine-messenger',
                default => null,
            },
            'amqp' => match (true) {
                !\extension_loaded('amqp') => 'ext-amqp',
                !class_exists(self::AMQP_FACTORY) => 'symfony/amqp-messenger (composer require --dev symfony/amqp-messenger)',
                !self::canConnect(self::env('AMQP_HOST') ?? 'localhost', 5672) => 'a RabbitMQ server',
                default => null,
            },
            default => throw new \InvalidArgumentException($transport),
        };
        if (null === $missing) {
            return;
        }

        $required = explode(',', self::env(self::REQUIRE_TRANSPORTS_ENV) ?? '');
        if (\in_array($transport, array_map(trim(...), $required), true)) {
            self::fail(\sprintf('The %s transport is required (%s) but %s is missing.', $transport, self::REQUIRE_TRANSPORTS_ENV, $missing));
        }

        self::markTestSkipped(\sprintf('The %s transport needs %s.', $transport, $missing));
    }

    /** Messages and pool states left by a previous run would break the assertions. */
    private function clearState(string $transport): void
    {
        if ('redis' === $transport) {
            $redis = new \Redis();
            $redis->connect(self::env('REDIS_HOST') ?? 'localhost');
            $redis->flushAll();

            return;
        }

        $receivers = $this->service('messenger.receiver_locator', ContainerInterface::class);
        foreach (['catalog', 'sales', 'sales_order'] as $receiverName) {
            $receiver = $receivers->get($receiverName);
            self::assertInstanceOf(ReceiverInterface::class, $receiver);
            do {
                $envelopes = [...$receiver->get()];
                foreach ($envelopes as $envelope) {
                    $receiver->ack($envelope);
                }
            } while ([] !== $envelopes);
        }

        $testContainer = $this->service('test.service_container', ContainerInterface::class);
        $cache = $testContainer->get('cache.app');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    /** @return array<string, AggregatingReceiverMessageCount> */
    private function messageCountsByPool(): array
    {
        $receivers = $this->service('messenger.receiver_locator', ContainerInterface::class);
        $counts = [];
        foreach ($this->service(RequiresSupervisorPoolConfigs::class, RequiresSupervisorPoolConfigs::class)->poolConfigs as $poolConfig) {
            $counts[$poolConfig->name()] = AggregatingReceiverMessageCount::createFromReceiverIds($poolConfig->receiverIds(), $receivers);
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = ($this->kernel ?? throw new \LogicException('The kernel must be booted first.'))->getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function supervisorOutput(): string
    {
        if (null === $this->supervisor) {
            return '';
        }
        $lines = \array_slice(explode("\n", trim($this->supervisor->getOutput().$this->supervisor->getErrorOutput())), -40);

        return "\nSupervisor output (running: ".var_export($this->supervisor->isRunning(), true)."):\n".implode("\n", $lines);
    }

    /** Waits up to 30 seconds: starting PHP processes is slow on some systems (Windows, Docker on macOS). */
    private static function waitUntil(\Closure $condition): bool
    {
        $deadline = microtime(true) + 30;
        do {
            if ($condition()) {
                return true;
            }
            usleep(50_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    private static function canConnect(string $host, int $port): bool
    {
        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, 1.0);
        if (false === $socket) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
