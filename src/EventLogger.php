<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Log structured messages/events throughout the system to support building UIs with logging visualization tools like
 * Kibana.
 *
 * Wraps a PSR-3 logger instead of implementing it, so it stays compatible with psr/log 1, 2 and 3.
 */
final class EventLogger
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * @param array<string, mixed> $context
     * @param LogLevel::*          $level
     */
    public function logEvent(string $message, string $event, array $context = [], string $level = LogLevel::INFO): void
    {
        $this->log($level, $message, [
            'messenger_auto_scale_event' => $event,
            'messenger_auto_scale_event_'.$event.'_context' => $context,
        ]);
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        $this->logger->log($level, $message, $context);
    }
}
