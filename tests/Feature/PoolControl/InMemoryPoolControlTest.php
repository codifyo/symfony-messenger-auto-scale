<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControlTestOutline;

final class InMemoryPoolControlTest extends PoolControlTestOutline
{
    public function createPoolControls(): array {
        $control = new PoolControl\InMemoryPoolControl();
        return [$control, $control];
    }
}
