<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature;

use Psr\Container\ContainerInterface;

final class ArrayContainer implements ContainerInterface
{
    /** @var array<string, mixed> */
    private array $services;

    /** @param array<string, mixed> $services */
    public function __construct(array $services) {
        $this->services = $services;
    }

    public function get(string $id): mixed {
        return $this->services[$id];
    }

    public function has(string $id): bool {
        return isset($this->services[$id]);
    }
}
