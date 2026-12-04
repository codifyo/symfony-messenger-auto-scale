<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale;

final class PoolConfig implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $attributes all the options of the pool, including the unknown keys (e.g. heartbeat_interval)
     */
    public function __construct(
        private ?int $minProcs = null,
        private ?int $maxProcs = null,
        /** Max number of messages allowed for a single proc */
        private int $messageRate = 100,
        /** The time it takes in seconds before we start scaling up over provisioned procs */
        private int $scaleUpThresholdSeconds = 5,
        /** The time it takes in seconds before we start scaling down over provisioned procs */
        private int $scaleDownThresholdSeconds = 60,
        private array $attributes = [],
    ) {
    }

    /** @param array<string, mixed> $poolConfig */
    public static function createFromOptionsArray(array $poolConfig): self
    {
        return new self(
            self::intOption($poolConfig, 'min_procs'),
            self::intOption($poolConfig, 'max_procs'),
            self::intOption($poolConfig, 'message_rate') ?? 100,
            self::intOption($poolConfig, 'scale_up_threshold_seconds') ?? 5,
            self::intOption($poolConfig, 'scale_down_threshold_seconds') ?? 60,
            $poolConfig
        );
    }

    public function minProcs(): ?int
    {
        return $this->minProcs;
    }

    public function maxProcs(): ?int
    {
        return $this->maxProcs;
    }

    public function withMinMax(?int $minProcs, ?int $maxProcs): self
    {
        $self = clone $this;
        $self->minProcs = $minProcs;
        $self->maxProcs = $maxProcs;

        return $self;
    }

    public function withMinProcs(?int $minProcs): self
    {
        $self = clone $this;
        $self->minProcs = $minProcs;

        return $self;
    }

    public function withMaxProcs(?int $maxProcs): self
    {
        $self = clone $this;
        $self->maxProcs = $maxProcs;

        return $self;
    }

    public function messageRate(): int
    {
        return $this->messageRate;
    }

    public function withMessageRate(int $messageRate): self
    {
        $self = clone $this;
        $self->messageRate = $messageRate;

        return $self;
    }

    public function scaleUpThresholdSeconds(): int
    {
        return $this->scaleUpThresholdSeconds;
    }

    public function withScaleUpThresholdSeconds(int $scaleUpThresholdSeconds): self
    {
        $self = clone $this;
        $self->scaleUpThresholdSeconds = $scaleUpThresholdSeconds;

        return $self;
    }

    public function scaleDownThresholdSeconds(): int
    {
        return $this->scaleDownThresholdSeconds;
    }

    public function withScaleDownThresholdSeconds(int $scaleDownThresholdSeconds): self
    {
        $self = clone $this;
        $self->scaleDownThresholdSeconds = $scaleDownThresholdSeconds;

        return $self;
    }

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    /** Console command run by the workers ("worker_command" option), null for the default one. */
    public function workerCommand(): ?string
    {
        $command = $this->attributes['worker_command'] ?? null;

        return \is_string($command) ? $command : null;
    }

    /**
     * Options of the worker command ("worker_command_options" option), null when not configured.
     *
     * @return list<string>|null
     */
    public function workerCommandOptions(): ?array
    {
        $options = $this->attributes['worker_command_options'] ?? null;
        if (!\is_array($options)) {
            return null;
        }

        return array_values(array_map(static fn (mixed $option): string => \is_scalar($option) ? (string) $option : '', $options));
    }

    /**
     * Options of the PHP binary running the workers ("php_options" option), e.g. ["-d", "memory_limit=512M"].
     *
     * @return list<string>
     */
    public function phpOptions(): array
    {
        $options = $this->attributes['php_options'] ?? null;
        if (!\is_array($options)) {
            return [];
        }

        return array_values(array_map(static fn (mixed $option): string => \is_scalar($option) ? (string) $option : '', $options));
    }

    /**
     * Environment variables of the workers ("env" option), added to those of the supervisor.
     *
     * @return array<string, string>
     */
    public function env(): array
    {
        $env = $this->attributes['env'] ?? null;
        if (!\is_array($env)) {
            return [];
        }

        $variables = [];
        foreach ($env as $name => $value) {
            $variables[(string) $name] = match (true) {
                \is_bool($value) => $value ? '1' : '0',
                \is_scalar($value) => (string) $value,
                default => '',
            };
        }

        return $variables;
    }

    /**
     * The "scalers" chain of the pool (type and resolved options of each scaler, outermost first), null when the pool
     * uses the default scaler.
     *
     * @return list<array<string, mixed>>|null
     */
    public function scalers(): ?array
    {
        $scalers = $this->attributes['scalers'] ?? null;
        if (!\is_array($scalers) || [] === $scalers) {
            return null;
        }

        $chain = [];
        foreach ($scalers as $scaler) {
            if (\is_array($scaler)) {
                $chain[] = array_combine(array_map(strval(...), array_keys($scaler)), array_values($scaler));
            }
        }

        return $chain;
    }

    /**
     * Seconds to wait for the workers to finish their message when the pool stops, before killing them
     * ("stop_deadline" option); null (the default) to wait indefinitely, 0 to kill them immediately.
     */
    public function stopDeadline(): ?int
    {
        return self::intOption($this->attributes, 'stop_deadline');
    }

    /** Seconds between two heartbeats of the pool ("heartbeat_interval" option). */
    public function heartbeatInterval(): ?int
    {
        return self::intOption($this->attributes, 'heartbeat_interval');
    }

    /** Number of pending messages above which an alert is raised ("backed_up_alert_threshold" option). */
    public function backedUpAlertThreshold(): ?int
    {
        return self::intOption($this->attributes, 'backed_up_alert_threshold');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'minProcs' => $this->minProcs,
            'maxProcs' => $this->maxProcs,
            'messageRate' => $this->messageRate,
            'scaleUpThresholdSeconds' => $this->scaleUpThresholdSeconds,
            'scaleDownThresholdSeconds' => $this->scaleDownThresholdSeconds,
            'attributes' => $this->attributes,
        ];
    }

    /** @param array<string, mixed> $options */
    private static function intOption(array $options, string $name): ?int
    {
        $value = $options[$name] ?? null;

        return \is_int($value) || (\is_string($value) && is_numeric($value)) ? (int) $value : null;
    }
}
