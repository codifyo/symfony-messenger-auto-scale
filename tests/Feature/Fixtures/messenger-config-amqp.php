<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\CatalogMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\SalesMessage;

// The receivers of messenger-config.yaml on the AMQP transport (RabbitMQ), without Redis. Needs ext-amqp and
// symfony/amqp-messenger, which is not a dev dependency (it requires ext-amqp): installed by the CI job only.
return static function (ContainerConfigurator $container): void {
    $container->parameters()->set('env(AMQP_HOST)', 'localhost');

    $container->extension('framework', [
        // A local cache: the supervisor, its workers and the tests run on the same host.
        'cache' => ['app' => 'cache.adapter.filesystem'],
        'messenger' => [
            'transports' => [
                // One exchange and one queue per transport, named after it ("%%2f": the "/" virtual host).
                'catalog' => 'amqp://guest:guest@%env(AMQP_HOST)%:5672/%%2f/catalog',
                'sales' => 'amqp://guest:guest@%env(AMQP_HOST)%:5672/%%2f/sales',
                'sales_order' => 'amqp://guest:guest@%env(AMQP_HOST)%:5672/%%2f/sales_order',
            ],
            'routing' => [
                CatalogMessage::class => 'catalog',
                SalesMessage::class => ['sales', 'sales_order'],
            ],
        ],
    ]);

    // Like the Redis one in framework-config.php: FrameworkBundle only registers the factory of a non-dev dependency.
    $container->services()
        ->set('messenger.transport.amqp.factory', 'Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransportFactory')
            ->tag('messenger.transport_factory');
};
