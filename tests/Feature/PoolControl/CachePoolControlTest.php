<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControl;

use Codifyo\SymfonyMessengerAutoScale\PoolControl\CachePoolControl;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\PoolControlTestOutline;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CachePoolControlTest extends PoolControlTestOutline
{
    /** @return array{CachePoolControl, CachePoolControl} */
    public function createPoolControls(): array
    {
        $control = new CachePoolControl(new ArrayAdapter(), 'test');

        return [$control, $control];
    }
}
