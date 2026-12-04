<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Codifyo\SymfonyMessengerAutoScale\MessengerAutoScaleBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

/**
 * Minimal kernel booting FrameworkBundle + MessengerAutoScaleBundle with a given set of config files.
 * Each set of config files gets its own container class and cache directory.
 */
final class TestKernel extends Kernel
{
    /** Services made public so the tests can fetch them from the container. */
    private const PUBLIC_SERVICES_PATTERN = '/^(Codifyo\\\\.*|krak\..*|messenger\.receiver_locator|.*MessageBus.*)$/';

    /** @param list<string> $configFiles */
    public function __construct(private readonly array $configFiles)
    {
        parent::__construct('test', true);
    }

    /** Environment variable selecting the transport of the fixture console: redis (default), doctrine or amqp. */
    public const TRANSPORT_ENV = 'MESSENGER_AUTO_SCALE_TEST_TRANSPORT';

    /** Config used by the fixture console (supervisor and workers spawned by the tests, which inherit its env). */
    public static function withDefaultConfig(): self
    {
        $transport = getenv(self::TRANSPORT_ENV);

        return self::forTransport(\is_string($transport) && '' !== $transport ? $transport : 'redis');
    }

    /** The default receivers and pools, on the given transport: redis, doctrine or amqp. */
    public static function forTransport(string $transport): self
    {
        return new self([
            match ($transport) {
                'redis' => __DIR__.'/messenger-config.yaml',
                'doctrine' => __DIR__.'/messenger-config-doctrine.php',
                'amqp' => __DIR__.'/messenger-config-amqp.php',
                default => throw new \InvalidArgumentException(\sprintf('Unknown test transport "%s".', $transport)),
            },
            __DIR__.'/auto-scale-config.yaml',
        ]);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new MessengerAutoScaleBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(__DIR__.'/framework-config.php');
        $loader->load(__DIR__.'/services.php');
        foreach ($this->configFiles as $configFile) {
            $loader->load($configFile);
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new MakeServicesPublicPass(self::PUBLIC_SERVICES_PATTERN));
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return $this->getTestDir().'/cache';
    }

    public function getLogDir(): string
    {
        return $this->getTestDir().'/log';
    }

    /**
     * Since Symfony 7.4, debug kernels dump a config reference (reference.php, schema.json) into the config
     * directory of the project, i.e. the root of this repository: redirect it to the test directory.
     */
    /** @return array<string, mixed> */
    protected function getKernelParameters(): array
    {
        /** @var array<string, mixed> $parameters */
        $parameters = parent::getKernelParameters();
        if (\array_key_exists('.kernel.config_dir', $parameters)) {
            $parameters['.kernel.config_dir'] = $this->getTestDir().'/config';
        }

        return $parameters;
    }

    protected function getContainerClass(): string
    {
        return 'TestKernel'.$this->getConfigHash().'Container';
    }

    private function getTestDir(): string
    {
        return sys_get_temp_dir().'/codifyo-messenger-auto-scale-tests/'.Kernel::VERSION.'/'.$this->getConfigHash();
    }

    private function getConfigHash(): string
    {
        return substr(md5(implode('|', $this->configFiles)), 0, 12);
    }
}
