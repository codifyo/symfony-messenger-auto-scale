<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\AutoScale;

use Codifyo\SymfonyMessengerAutoScale\AutoScale;

/** Applies a scale up/down computed by the wrapped scaler only once it has been needed for a threshold duration. */
final class DebouncingAutoScale implements AutoScale
{
    public const SCALE_UP = 'up';
    public const SCALE_DOWN = 'down';

    /**
     * @param int|null $scaleUpThresholdSeconds   null to use the scale_up_threshold_seconds of the pool config
     * @param int|null $scaleDownThresholdSeconds null to use the scale_down_threshold_seconds of the pool config
     */
    public function __construct(
        private readonly AutoScale $autoScale,
        private readonly ?int $scaleUpThresholdSeconds = null,
        private readonly ?int $scaleDownThresholdSeconds = null,
    ) {
    }

    public function __invoke(AutoScaleRequest $req): AutoScaleResponse
    {
        $resp = ($this->autoScale)($req);
        $timeSinceLastCall = $req->timeSinceLastCall();
        if (null === $timeSinceLastCall || $resp->expectedNumProcs() === $req->numProcs() || 0 === $req->numProcs()) {
            return $this->respWithDebounceSinceNeededScale($resp, null, null);
        }

        $scaleDirection = $resp->expectedNumProcs() > $req->numProcs() ? self::SCALE_UP : self::SCALE_DOWN;

        // number of seconds for a scale event to be active before allowing scale event
        $scaleThreshold = self::SCALE_UP === $scaleDirection
            ? $this->scaleUpThresholdSeconds ?? $req->poolConfig()->scaleUpThresholdSeconds()
            : $this->scaleDownThresholdSeconds ?? $req->poolConfig()->scaleDownThresholdSeconds();

        [$timeSinceNeededScale, $scaleDirectionSinceNeededScale] = $this->debounceSinceNeededScale($req);

        $debouncedResp = $resp->withExpectedNumProcs($req->numProcs());
        if (null === $timeSinceNeededScale || $scaleDirection !== $scaleDirectionSinceNeededScale) {
            return $this->respWithDebounceSinceNeededScale($debouncedResp, 0, $scaleDirection);
        }
        $updatedTimeSinceNeededScale = $timeSinceNeededScale + $timeSinceLastCall;
        if ($updatedTimeSinceNeededScale < $scaleThreshold) {
            return $this->respWithDebounceSinceNeededScale($debouncedResp, $updatedTimeSinceNeededScale, $scaleDirection);
        }

        return $this->respWithDebounceSinceNeededScale($resp, null, null);
    }

    /** @return array{?int, ?string} */
    private function debounceSinceNeededScale(AutoScaleRequest $req): array
    {
        $state = $req->state()['debounce_since_needed_scale'] ?? null;
        if (!\is_array($state)) {
            return [null, null];
        }

        $timeSinceNeededScale = $state[0] ?? null;
        $scaleDirection = $state[1] ?? null;

        return [
            \is_int($timeSinceNeededScale) ? $timeSinceNeededScale : null,
            \is_string($scaleDirection) ? $scaleDirection : null,
        ];
    }

    private function respWithDebounceSinceNeededScale(AutoScaleResponse $resp, ?int $timeSinceNeededScale, ?string $scaleDirection): AutoScaleResponse
    {
        return $resp->withAddedState(['debounce_since_needed_scale' => [$timeSinceNeededScale, $scaleDirection]]);
    }
}
