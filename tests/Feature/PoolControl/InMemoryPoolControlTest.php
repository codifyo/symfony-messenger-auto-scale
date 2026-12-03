<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControlTestOutline;

final class InMemoryPoolControlTest extends PoolControlTestOutline
{
    /** @return array{InMemoryPoolControl, InMemoryPoolControl} */
    public function createPoolControls(): array
    {
        $control = new InMemoryPoolControl();

        return [$control, $control];
    }
}
