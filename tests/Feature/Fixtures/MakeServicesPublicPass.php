<?php

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** Makes the services and aliases whose id matches the pattern public, so the tests can fetch them. */
final class MakeServicesPublicPass implements CompilerPassInterface
{
    private string $pattern;

    public function __construct(string $pattern) {
        $this->pattern = $pattern;
    }

    public function process(ContainerBuilder $container): void {
        foreach ($container->getDefinitions() as $id => $definition) {
            if (preg_match($this->pattern, $id)) {
                $definition->setPublic(true);
            }
        }

        foreach ($container->getAliases() as $id => $alias) {
            if (preg_match($this->pattern, $id)) {
                $alias->setPublic(true);
            }
        }
    }
}
