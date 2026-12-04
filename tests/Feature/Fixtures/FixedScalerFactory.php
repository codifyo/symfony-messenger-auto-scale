<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleRequest;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScaleResponse;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory;

/** Custom scaler of the test application: always the same number of workers ("procs" option). */
final class FixedScalerFactory implements AutoScalerFactory
{
    public static function getType(): string
    {
        return 'fixed';
    }

    public static function isWrapping(): bool
    {
        return false;
    }

    public static function resolveOptions(array $options): array
    {
        $procs = $options['procs'] ?? 1;
        if (!\is_int($procs) || [] !== array_diff(array_keys($options), ['procs'])) {
            throw new \InvalidArgumentException('The "fixed" scaler only accepts an integer "procs" option.');
        }

        return ['procs' => $procs];
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        $procs = \is_int($options['procs'] ?? null) ? $options['procs'] : 1;

        return new class($procs) implements AutoScale {
            public function __construct(private readonly int $procs)
            {
            }

            public function __invoke(AutoScaleRequest $req): AutoScaleResponse
            {
                return new AutoScaleResponse($req->state(), $this->procs);
            }
        };
    }
}
