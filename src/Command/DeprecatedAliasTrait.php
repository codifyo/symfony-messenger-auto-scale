<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The commands were named krak:auto-scale:* in krak/symfony-messenger-auto-scale. These names remain as deprecated
 * aliases: running a command through one of them triggers a deprecation and prints a warning.
 *
 * @internal
 */
trait DeprecatedAliasTrait
{
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $invokedName = $input->getFirstArgument();
        if (!\is_string($invokedName) || !str_starts_with($invokedName, 'krak:')) {
            return;
        }

        $message = \sprintf('The "%s" command is deprecated, use "%s" instead.', $invokedName, (string) $this->getName());
        trigger_deprecation('codifyo/symfony-messenger-auto-scale', '1.0', $message);

        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln('<comment>'.$message.'</comment>');
    }
}
