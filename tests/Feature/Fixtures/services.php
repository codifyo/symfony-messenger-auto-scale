<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\FixedScalerFactory;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\HandleCatalogMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\HandleSalesMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\Message\HandleSalesOrderMessage;
use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\RequiresSupervisorPoolConfigs;

return static function (ContainerConfigurator $configurator): void {
    $configurator
        ->services()
            ->defaults()
                ->public()
            ->set(RequiresSupervisorPoolConfigs::class)
                ->args([
                    service('krak.messenger_auto_scale.supervisor_pool_configs'),
                    service('krak.messenger_auto_scale.receiver_to_pool_mapping'),
                ])
            // Custom scaler factory: registered through autoconfiguration.
            ->set(FixedScalerFactory::class)
                ->autoconfigure()
            ->set(HandleCatalogMessage::class)
                ->tag('messenger.message_handler')
            ->set(HandleSalesMessage::class)
                ->tag('messenger.message_handler')
            ->set(HandleSalesOrderMessage::class)
                ->tag('messenger.message_handler')
    ;
};
