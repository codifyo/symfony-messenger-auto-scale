<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class HandleCatalogMessage
{
    public function __invoke(CatalogMessage $message): void {
        HandledMessageLog::append('catalog: ' . $message->id);
    }
}
