<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControlTestOutline;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CachePoolControlTest extends PoolControlTestOutline
{
    public function createPoolControls(): array {
        $control = new PoolControl\CachePoolControl(new ArrayAdapter(), 'test');
        return [$control, $control];
    }
}
