<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

/**
 * @phpstan-import-type AutoScaleState from AutoScaleRequest
 */
final class AutoScaleResponse
{
    private int $expectedNumProcs;

    /** @param AutoScaleState|null $state */
    public function __construct(private ?array $state, int $expectedNumProcs)
    {
        if ($expectedNumProcs < 0) {
            throw new \RuntimeException('Expected number of procs must be zero or greater.');
        }
        $this->expectedNumProcs = $expectedNumProcs;
    }

    /** @return AutoScaleState|null */
    public function state(): ?array
    {
        return $this->state;
    }

    /** @param AutoScaleState|null $state */
    public function withState(?array $state): self
    {
        $self = clone $this;
        $self->state = $state;

        return $self;
    }

    /** @param AutoScaleState $stateToMerge */
    public function withAddedState(array $stateToMerge): self
    {
        return $this->withState(array_merge($this->state ?? [], $stateToMerge));
    }

    public function expectedNumProcs(): int
    {
        return $this->expectedNumProcs;
    }

    public function withExpectedNumProcs(int $expectedNumProcs): self
    {
        $self = clone $this;
        $self->expectedNumProcs = $expectedNumProcs;

        return $self;
    }
}
