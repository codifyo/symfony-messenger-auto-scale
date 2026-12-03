<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleCatalogMessage
{
    public function __invoke(CatalogMessage $message): void
    {
        HandledMessageLog::append('catalog: '.$message->id);
    }
}
