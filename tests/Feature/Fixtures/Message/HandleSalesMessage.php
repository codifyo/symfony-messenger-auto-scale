<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleSalesMessage
{
    public function __invoke(SalesMessage $message) {
        HandledMessageLog::append('sales: ' . $message->id);
    }
}
