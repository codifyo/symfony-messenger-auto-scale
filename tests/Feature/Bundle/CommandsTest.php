<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Bundle;

use Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

final class CommandsTest extends TestCase
{
    private ?TestKernel $kernel = null;

    /** @var callable|null */
    private $previousExceptionHandler;

    private string|false $previousShellVerbosity = false;

    protected function setUp(): void
    {
        $this->previousExceptionHandler = set_exception_handler(null);
        set_exception_handler($this->previousExceptionHandler);

        // phpunit.xml.dist sets SHELL_VERBOSITY=-1 (quiet). Recent Symfony versions isolate it in ApplicationTester,
        // Symfony 6.4.0 does not: use the normal verbosity to read the output of the commands.
        $this->previousShellVerbosity = getenv('SHELL_VERBOSITY');
        $this->setShellVerbosity('0');
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->setShellVerbosity(false === $this->previousShellVerbosity ? null : $this->previousShellVerbosity);

        // The console application registers an exception handler (as KernelTestCase does, restore the previous one).
        for ($i = 0; $i < 10; ++$i) {
            $currentHandler = set_exception_handler(null);
            restore_exception_handler();
            if ($currentHandler === $this->previousExceptionHandler) {
                break;
            }
            restore_exception_handler();
        }
    }

    /** @return \Iterator<string, array{string, string}> */
    public static function provide_commands(): \Iterator
    {
        yield 'consume' => ['messenger-auto-scale:consume', 'krak:auto-scale:consume'];
        yield 'alert' => ['messenger-auto-scale:alert', 'krak:auto-scale:alert'];
        yield 'pool:pause' => ['messenger-auto-scale:pool:pause', 'krak:auto-scale:pool:pause'];
        yield 'pool:restart' => ['messenger-auto-scale:pool:restart', 'krak:auto-scale:pool:restart'];
        yield 'pool:resume' => ['messenger-auto-scale:pool:resume', 'krak:auto-scale:pool:resume'];
        yield 'pool:status' => ['messenger-auto-scale:pool:status', 'krak:auto-scale:pool:status'];
    }

    #[DataProvider('provide_commands')]
    #[Test]
    public function commands_are_named_messenger_auto_scale_with_their_krak_name_as_alias(string $name, string $krakName): void
    {
        $application = $this->createApplication();

        $command = $application->find($name);

        self::assertSame($name, $command->getName());
        self::assertSame([$krakName], $command->getAliases());
        self::assertSame($command, $application->find($krakName));
    }

    #[Test]
    public function running_a_command_by_its_name_does_not_warn(): void
    {
        $tester = $this->runCommand('messenger-auto-scale:pool:status');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('catalog', $tester->getDisplay());
        self::assertStringNotContainsString('deprecated', $tester->getDisplay());
    }

    #[Test]
    public function running_a_command_by_its_krak_alias_warns_about_the_deprecation(): void
    {
        $tester = $this->runCommand('krak:auto-scale:pool:status');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('catalog', $tester->getDisplay());
        self::assertStringContainsString(
            'The "krak:auto-scale:pool:status" command is deprecated, use "messenger-auto-scale:pool:status" instead.',
            $tester->getDisplay()
        );
    }

    #[Test]
    public function pool_commands_act_on_the_shared_pool_control(): void
    {
        $application = $this->createApplication();
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'messenger-auto-scale:pool:pause', 'names' => ['catalog']]);
        self::assertStringContainsString('Pausing Pool: catalog', $tester->getDisplay());

        $tester->run(['command' => 'messenger-auto-scale:pool:status']);
        self::assertMatchesRegularExpression('/catalog\s*\|.*\|\s*1\s*\|/', $tester->getDisplay(), 'The paused pool should stop.');
    }

    private function setShellVerbosity(?string $verbosity): void
    {
        if (null === $verbosity) {
            putenv('SHELL_VERBOSITY');
            unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

            return;
        }

        putenv('SHELL_VERBOSITY='.$verbosity);
        $_ENV['SHELL_VERBOSITY'] = $_SERVER['SHELL_VERBOSITY'] = $verbosity;
    }

    private function runCommand(string $name): ApplicationTester
    {
        $tester = new ApplicationTester($this->createApplication());
        $tester->run(['command' => $name]);

        return $tester;
    }

    private function createApplication(): Application
    {
        $this->kernel = new TestKernel([
            __DIR__.'/../Fixtures/messenger-config-with-priority.yaml',
            __DIR__.'/../Fixtures/auto-scale-config-for-commands.yaml',
        ]);
        $application = new Application($this->kernel);
        $application->setAutoExit(false);

        return $application;
    }
}
