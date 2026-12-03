<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message;

final class SalesMessage
{
    /**
     * @var int
     */
    public $id;

    public function __construct(int $id)
    {
        $this->id = $id;
    }
}
