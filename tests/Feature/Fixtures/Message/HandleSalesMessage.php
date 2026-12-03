<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleSalesMessage
{
    public function __invoke(SalesMessage $message): void
    {
        HandledMessageLog::append('sales: '.$message->id);
    }
}
