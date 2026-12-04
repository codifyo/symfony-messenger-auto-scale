<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\BusyWorker;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;

/** Runs in the workers (messenger:consume): marks the worker busy while it handles a message. */
final class WorkerBusyGuard implements EventSubscriberInterface
{
    public function __construct(private readonly BusyWorkerManager $busyWorkerManager)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            WorkerStartedEvent::class => 'onWorkerStarted',
            WorkerMessageReceivedEvent::class => 'onMessageReceived',
            WorkerMessageHandledEvent::class => 'onMessageDone',
            WorkerMessageFailedEvent::class => 'onMessageDone',
            WorkerStoppedEvent::class => 'onMessageDone',
        ];
    }

    public function onWorkerStarted(): void
    {
        $this->busyWorkerManager->cleanup();
    }

    public function onMessageReceived(): void
    {
        $this->busyWorkerManager->markBusy();
    }

    public function onMessageDone(): void
    {
        $this->busyWorkerManager->markIdle();
    }
}
