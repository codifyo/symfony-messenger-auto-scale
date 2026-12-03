<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleSalesOrderMessage
{
    public function __invoke(SalesMessage $message): void
    {
        HandledMessageLog::append('sales-order: '.$message->id);
    }
}
