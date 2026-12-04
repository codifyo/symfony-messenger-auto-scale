<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\CatalogMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\SalesMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestConnectionRegistry;

// The receivers of messenger-config.yaml on the Doctrine transport (SQLite), without Redis.
return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        // A local cache: the supervisor, its workers and the tests run on the same host.
        'cache' => ['app' => 'cache.adapter.filesystem'],
        'messenger' => [
            'transports' => [
                'catalog' => 'doctrine://default?queue_name=catalog',
                'sales' => 'doctrine://default?queue_name=sales',
                'sales_order' => 'doctrine://default?queue_name=sales_order',
            ],
            'routing' => [
                CatalogMessage::class => 'catalog',
                SalesMessage::class => ['sales', 'sales_order'],
            ],
        ],
    ]);

    // Like the Redis one in framework-config.php: FrameworkBundle only registers the factory of a non-dev dependency.
    $container->services()
        ->set('doctrine', TestConnectionRegistry::class)
        ->set('messenger.transport.doctrine.factory', 'Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory')
            ->args([service('doctrine')])
            ->tag('messenger.transport_factory');
};
