<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/** take a collection of receivers and return the total count of pending messages */
final class AggregatingReceiverMessageCount implements MessageCountAwareInterface
{
    /** @var list<ReceiverInterface> */
    private readonly array $receivers;

    public function __construct(ReceiverInterface ...$receivers)
    {
        $this->receivers = array_values($receivers);
    }

    /** @param list<string> $receiverIds */
    public static function createFromReceiverIds(array $receiverIds, ContainerInterface $receiversById): self
    {
        return new self(...array_map(static function (string $receiverId) use ($receiversById): ReceiverInterface {
            $receiver = $receiversById->get($receiverId);
            if (!$receiver instanceof ReceiverInterface) {
                throw new \LogicException(\sprintf('The service "%s" of the receiver locator is not a messenger receiver.', $receiverId));
            }

            return $receiver;
        }, $receiverIds));
    }

    /** Whether at least one of the receivers can count its messages (MessageCountAwareInterface). */
    public function canCountMessages(): bool
    {
        foreach ($this->receivers as $receiver) {
            if ($receiver instanceof MessageCountAwareInterface) {
                return true;
            }
        }

        return false;
    }

    public function getMessageCount(): int
    {
        return array_reduce(
            $this->receivers,
            static fn (int $sum, ReceiverInterface $receiver): int => $receiver instanceof MessageCountAwareInterface ? $receiver->getMessageCount() + $sum : $sum,
            0,
        );
    }
}
