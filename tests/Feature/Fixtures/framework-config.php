<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Messenger\Bridge\Redis\Transport\RedisTransportFactory;

return static function (ContainerConfigurator $container): void {
    // Redis host of the test environment: "redis" in docker compose, "127.0.0.1" in the CI.
    $container->parameters()->set('env(REDIS_HOST)', 'localhost');

    $framework = [
        'secret' => 'test',
        'test' => true,
        'cache' => [
            'app' => 'cache.adapter.redis',
            'prefix_seed' => 'test',
            'default_redis_provider' => 'redis://%env(REDIS_HOST)%:6379',
        ],
    ];

    if (Kernel::VERSION_ID < 70000) { // @phpstan-ignore smaller.alwaysFalse (depends on the installed Symfony version)
        // Opt in to the Symfony 7 defaults to avoid deprecations on Symfony 6.4.
        $framework += [
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ];
    }

    $container->extension('framework', $framework);

    // FrameworkBundle only registers the Redis transport factory when symfony/redis-messenger is a non-dev
    // dependency of the root package (ContainerBuilder::willBeAvailable()); here it is a dev dependency.
    $container->services()
        ->set('messenger.transport.redis.factory', RedisTransportFactory::class)
            ->tag('messenger.transport_factory');
};
