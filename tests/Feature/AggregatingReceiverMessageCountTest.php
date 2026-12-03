<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Codifyo\SymfonyMessengerAutoScale\AggregatingReceiverMessageCount;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AggregatingReceiverMessageCountTest extends TestCase
{
    #[Test]
    public function creation_from_receiver_locator(): void
    {
        $getMessageCount = AggregatingReceiverMessageCount::createFromReceiverIds(['a', 'b'], new ArrayContainer([
            'a' => new StaticGetMessageCount(5),
            'b' => new StaticGetMessageCount(4),
        ]));
        $this->assertEquals(9, $getMessageCount->getMessageCount());
    }
}
