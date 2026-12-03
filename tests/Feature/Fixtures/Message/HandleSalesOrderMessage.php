<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleSalesOrderMessage
{
    public function __invoke(SalesMessage $message) {
        HandledMessageLog::append('sales-order: ' . $message->id);
    }
}
