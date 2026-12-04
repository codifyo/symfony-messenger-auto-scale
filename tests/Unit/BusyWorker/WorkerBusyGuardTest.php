<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\BusyWorker;

use Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager;
use Codifyo\SymfonyMessengerAutoScale\BusyWorker\WorkerBusyGuard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;
use Symfony\Component\Messenger\Worker;

final class WorkerBusyGuardTest extends TestCase
{
    #[Test]
    public function marks_the_worker_busy_while_it_handles_a_message(): void
    {
        $manager = new class implements BusyWorkerManager {
            /** @var list<string> */
            public array $calls = [];

            public function markBusy(): void
            {
                $this->calls[] = 'busy';
            }

            public function markIdle(): void
            {
                $this->calls[] = 'idle';
            }

            public function isProcessBusy(int $pid): bool
            {
                return false;
            }

            public function busyPids(): array
            {
                return [];
            }

            public function cleanup(): void
            {
                $this->calls[] = 'cleanup';
            }
        };
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new WorkerBusyGuard($manager));
        $worker = $this->createStub(Worker::class);
        $envelope = new Envelope(new \stdClass());

        $dispatcher->dispatch(new WorkerStartedEvent($worker));
        $dispatcher->dispatch(new WorkerMessageReceivedEvent($envelope, 'sales'));
        $dispatcher->dispatch(new WorkerMessageHandledEvent($envelope, 'sales'));
        $dispatcher->dispatch(new WorkerMessageReceivedEvent($envelope, 'sales'));
        $dispatcher->dispatch(new WorkerMessageFailedEvent($envelope, 'sales', new \RuntimeException()));
        $dispatcher->dispatch(new WorkerStoppedEvent($worker));

        $this->assertSame(['cleanup', 'busy', 'idle', 'busy', 'idle', 'idle'], $manager->calls);
    }
}
