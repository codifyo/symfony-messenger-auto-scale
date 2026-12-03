<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\After;
use Psr\Container\ContainerInterface;

/** Boots a TestKernel for bundle tests (replaces nyholm/symfony-bundle-test). */
trait InitsKernel
{
    private ?TestKernel $kernel = null;

    /** @param list<string> $configFiles */
    private function given_the_kernel_is_booted_with_config_resources(array $configFiles): void
    {
        $this->kernel = new TestKernel($configFiles);
        $this->kernel->boot();
    }

    private function given_the_kernel_is_booted_with_messenger_and_auto_scale_config(): void
    {
        $this->given_the_kernel_is_booted_with_config_resources([
            __DIR__.'/../Fixtures/messenger-config.yaml',
            __DIR__.'/../Fixtures/auto-scale-config.yaml',
        ]);
    }

    private function getContainer(): ContainerInterface
    {
        if (!$this->kernel) {
            throw new \LogicException('The kernel must be booted first.');
        }

        return $this->kernel->getContainer();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function getService(string $id, string $class): object
    {
        $service = $this->getContainer()->get($id);
        if (!$service instanceof $class) {
            throw new \LogicException(\sprintf('The service "%s" is not an instance of "%s".', $id, $class));
        }

        return $service;
    }

    #[After]
    protected function shutdownKernel(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }
}
