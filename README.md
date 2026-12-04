# Symfony Messenger Auto Scaling

[![CI](https://github.com/codifyo/symfony-messenger-auto-scale/actions/workflows/ci.yml/badge.svg)](https://github.com/codifyo/symfony-messenger-auto-scale/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A supervisor for [Symfony Messenger](https://symfony.com/doc/current/messenger.html) workers that **scales the number
of `messenger:consume` processes with the size of the queues**, and stops them gracefully.

Workloads often fluctuate for long periods of time: instead of running a fixed number of workers, group your receivers
into **pools**, and the supervisor starts and stops workers in each pool to follow the demand.

> Maintained fork of [krakphp/symfony-messenger-auto-scale](https://github.com/krakphp/symfony-messenger-auto-scale)
> by RJ Garcia, which is no longer maintained. Migrating from it? See [UPGRADE.md](UPGRADE.md).

## Contents

- [Requirements](#requirements) · [Installation](#installation) · [Quick start](#quick-start) · [How it works](#how-it-works)
- [Configuration reference](#configuration-reference)
- [Receivers](#receivers)
- [Scaling](#scaling)
- [Workers](#workers)
- [Graceful shutdown](#graceful-shutdown) · [Deployment](#deployment)
- [Monitoring](#monitoring) · [Alerts](#alerts) · [Events](#events) · [Logs](#logs)
- [Extension points](#extension-points) · [Troubleshooting](#troubleshooting) · [Versioning](#versioning)
- [Development](#development) · [Credits](#credits)

## Requirements

- PHP 8.1+ (Symfony 8 requires PHP 8.4+)
- Symfony 6.4, 7.4 or 8.x, with Messenger enabled
- Transports that can count their messages (`MessageCountAwareInterface`: Redis, Doctrine, AMQP, …)
- A [PSR-6 cache](https://symfony.com/doc/current/cache.html) shared by the supervisor and the console commands
  (`cache.app` by default; use a shared backend such as Redis when they run on several hosts)
- Recommended: `ext-pcntl` (graceful stop on SIGTERM/SIGINT) and `ext-posix`
- Windows is supported for development only: signals do not exist there, so the workers are killed immediately when
  they stop (no graceful stop), and the busy worker guard cannot recognize them (Symfony Process runs them through
  `cmd.exe`)

## Installation

```bash
composer require codifyo/symfony-messenger-auto-scale
```

Without Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Codifyo\SymfonyMessengerAutoScale\MessengerAutoScaleBundle::class => ['all' => true],
];
```

## Quick start

```yaml
# config/packages/messenger_auto_scale.yaml
messenger_auto_scale:
  pools:
    sales:
      receivers: [sales_high, sales]   # consumed in this order
      min_procs: 0
      max_procs: 5
    default:
      receivers: "*"                   # every other receiver
      max_procs: 2
```

Then run the supervisor (under a process manager, see [Deployment](#deployment)):

```bash
php bin/console messenger-auto-scale:consume
```

Each second, the supervisor counts the pending messages of each pool and starts or stops `messenger:consume`
processes for its receivers.

## How it works

```mermaid
flowchart LR
    subgraph host["Host"]
        S["messenger-auto-scale:consume<br/>(supervisor)"]
        W1["messenger:consume sales_high sales"]
        W2["messenger:consume catalog"]
        S -- "starts / stops (SIGTERM)" --> W1
        S -- "starts / stops (SIGTERM)" --> W2
    end
    T[("Transports<br/>Redis, Doctrine, AMQP…")]
    C[("Shared state<br/>pool_control_cache")]
    CLI["pool:status · pool:pause · pool:config<br/>shutdown · drain-status · alert"]
    S -- "counts the pending messages" --> T
    W1 -- "consume" --> T
    W2 -- "consume" --> T
    S <-- "status, overrides,<br/>pause and shutdown requests" --> C
    CLI <--> C
```

One supervisor runs per host. Each second, for each pool, it:

1. counts the pending messages of the pool's receivers;
2. reads the shared state: pause or restart requests, configuration overrides (`pool:config`);
3. replaces the workers that died (with a growing delay when they crash right after starting);
4. asks the pool's [scaler](#scaling) how many workers it needs, and starts or stops `messenger:consume` processes
   (an idle worker is stopped first);
5. at each heartbeat, saves the status of the pool in the shared state (read by `pool:status` and the alerts) and logs
   it.

When it receives SIGTERM or SIGINT (or a `messenger-auto-scale:shutdown` request), it sends SIGTERM to all its
workers, which finish the message they are handling; the workers still running after the `stop_deadline` of their pool
are killed, then the supervisor exits. See [Graceful shutdown](#graceful-shutdown).

The console commands never talk to the supervisor directly: they read and write the shared state, a PSR-6 cache pool
that the supervisor and the commands must share (`pool_control_cache`).

## Configuration reference

`php bin/console config:dump-reference messenger_auto_scale` prints this reference, and
`php bin/console debug:config messenger_auto_scale` your resolved configuration.

```yaml
messenger_auto_scale:
  # Console used to start the workers (run with the PHP binary of the supervisor).
  console_path: '%kernel.project_dir%/bin/console'

  # Throw when a messenger receiver is not consumed by any pool.
  must_match_all_receivers: true

  # PSR-6 cache pool shared by the supervisor and the commands (status, pause, shutdown requests…).
  pool_control_cache: cache.app

  # Local directory of the "busy" markers of the workers (see "Graceful shutdown").
  busy_dir: '%kernel.project_dir%/var/messenger-auto-scale'
  busy_file_prefix: 'messenger-busy-'

  pools:
    sales:
      receivers: [sales_high, sales]   # list of receiver names, or a glob pattern: "sales*"   (required)

      # Default scaler (see "Scaling")…
      min_procs: 0                     # no limit when not set
      max_procs: 5                     # no limit when not set
      message_rate: 100                # messages per worker
      scale_up_threshold_seconds: 5
      scale_down_threshold_seconds: 60
      # …or a chain of scalers (cannot be combined with the keys above)
      # scalers:
      #   - { type: min-max, max_procs: 5 }
      #   - { type: queue-size, message_rate: 100 }

      worker_command: messenger:consume
      worker_command_options: ['--memory-limit=128M', '--time-limit=3600']
      php_options: ['-d', 'memory_limit=512M']  # options of the PHP binary running the workers
      env: { APP_WORKER_POOL: sales }        # environment variables of the workers (added to the supervisor's)

      stop_deadline: ~                 # seconds before killing busy workers when stopping; ~ = wait indefinitely
      heartbeat_interval: 60           # seconds between two heartbeats (status update + log)
      backed_up_alert_threshold: 1000  # see "Alerts"
```

## Receivers

`receivers` selects the messenger receivers (transports) consumed by a pool. A receiver is consumed by **one pool
only**.

- **A list of names** — `receivers: [sales_high, sales]`: exactly these receivers, consumed **in this order** (the
  workers run `messenger:consume sales_high sales`, so `sales_high` is emptied first). A listed receiver is reserved
  for its pool: no other pool can list it and no glob pattern matches it.
- **A glob pattern** — `receivers: "sales*"`, `"*"`: the matching receivers not taken by a previous pool, in the
  order of the messenger configuration.

```yaml
messenger_auto_scale:
  pools:
    default: { receivers: "*" }        # catalog and sales_order…
    sales: { receivers: [sales] }      # …because "sales" is reserved by this pool, even if declared after
```

Errors are reported when the container is compiled, with the list of the available receivers: unknown receiver,
receiver listed by two pools, pattern matching nothing, and — unless `must_match_all_receivers: false` — receivers
consumed by no pool.

**Failure transports** (`framework.messenger.failure_transport`) are never matched by a glob pattern and do not need a
pool: their messages are replayed on purpose with `messenger:failed:retry`. To consume one continuously anyway, list
it explicitly (`receivers: [failed]`).

> The `priority` option of a transport, used by krak to order the receivers of a glob pattern, is **deprecated**:
> the official transports (Redis, AMQP, Doctrine) reject unknown options. List the receivers in priority order
> instead.

## Scaling

### Default scaler

Without `scalers`, a pool uses the default chain: **queue size → debounce → min/max**:

1. `queue-size`: one worker per `message_rate` messages (`ceil(pending messages / message_rate)`);
2. `debounce`: a scale up (down) is applied only once it has been needed for `scale_up_threshold_seconds`
   (`scale_down_threshold_seconds`), to avoid flapping;
3. `min-max`: the result is clipped to `min_procs` / `max_procs`.

Example with two pools:

```yaml
messenger_auto_scale:
  pools:
    catalog: { receivers: [catalog], max_procs: 5, message_rate: 100, scale_up_threshold_seconds: 5, scale_down_threshold_seconds: 20 }
    sales: { receivers: [sales], min_procs: 5, message_rate: 10, scale_up_threshold_seconds: 5, scale_down_threshold_seconds: 20 }
```

| Seconds | Catalog queue | Catalog workers | Sales queue | Sales workers | Notes |
|---|---|---|---|---|---|
| start | 0 | 0 | 0 | 0 | Initial state |
| 0 | 0 | 0 | 0 | 5 | First run: sales scales up to `min_procs` |
| 2 | 1 | 1 | 60 | 5 | Catalog scales up from 0 immediately; sales waits for its threshold |
| 5 | 0 | 1 | 50 | 5 | Catalog waits before scaling down; sales resets its counter (no scale up needed anymore) |
| 6 | 0 | 1 | 60 | 5 | Sales needs to scale up again: the 5 seconds timer starts |
| 11 | 0 | 1 | 60 | 6 | Needed for 5 seconds: sales scales up |
| 22 | 0 | 0 | 60 | 6 | Catalog scales down after 20 seconds |

### Scalers chains

A pool can define its own chain, **outermost first**: each scaler adjusts the result of the next one, the last one
computes the number of workers.

```yaml
messenger_auto_scale:
  pools:
    sales:
      receivers: [sales]
      scalers:
        - { type: min-max, min_procs: 1, max_procs: 10 }
        - { type: debounce, scale_up_threshold_seconds: 5, scale_down_threshold_seconds: 60 }
        - { type: queue-unhandled, allow_queued_per_worker: 10 }
```

| Type | Kind | Options |
|---|---|---|
| `queue-size` | computes: one worker per `message_rate` messages | `message_rate` (default 100) |
| `queue-unhandled` | computes: **+1 worker** while the queues hold more than the threshold, **-1** when they are empty | `allow_queued` (fixed threshold) or `allow_queued_per_worker` (threshold × current workers); default 0 |
| `min-max` | wraps: clips to bounds | `min_procs`, `max_procs` (default: no limit) |
| `debounce` | wraps: delays scale ups/downs | `scale_up_threshold_seconds` (default 5), `scale_down_threshold_seconds` (default 60) |

The chains are validated when the container is compiled: known types, known and valid options, wrapping scalers
first and exactly one computing scaler last. See [Extension points](#extension-points) for custom scalers.

## Workers

Each worker is started as:

```
<PHP binary of the supervisor> <php_options…> <console_path> <worker_command> <worker_command_options…> <receivers…>
```

with the environment variables of the supervisor, plus the `env` of the pool, e.g.
`/usr/bin/php -d memory_limit=512M /app/bin/console messenger:consume --memory-limit=128M sales_high sales`. Use
`worker_command_options` for the [`messenger:consume` options](https://symfony.com/doc/current/messenger.html#consuming-messages-running-the-worker)
(`--memory-limit`, `--time-limit`, `--limit`…): a worker that exits is restarted by the supervisor, with a warning log
telling its exit code and signal. Use `php_options` for the PHP settings of the workers of a pool (`-d memory_limit=…`,
`-d opcache.enable_cli=1`…) and `env` for their environment variables (names: letters, digits and underscores).

A worker that dies less than 10 seconds after its start **crashed** (bad configuration, unreachable database…). After
the first crash, the pool waits 1, 2, 4… up to 60 seconds before starting workers again, instead of restarting them
in a loop; from the 5th consecutive crash, it logs an error.

## Graceful shutdown

Workers are never stopped in the middle of a message unless you allow it:

- They receive **SIGTERM**: `messenger:consume` finishes the message it is handling, then exits. The supervisor does
  not block meanwhile.
- **`stop_deadline`** (per pool, seconds): after it, the workers still running are killed. Not set (default): wait
  indefinitely; `0`: kill them immediately.
- When the supervisor stops, all the workers of all the pools are asked to stop at once and the deadlines of the pools
  run **in parallel**.
- When scaling down, an **idle worker** is stopped first: workers mark themselves busy while they handle a message
  (files in `busy_dir`, written by an event subscriber registered automatically).

The supervisor stops on **SIGTERM / SIGINT** (with `ext-pcntl`; Ctrl+C on Windows) or on request:

```bash
# Ask every running supervisor (sharing the pool_control_cache) to stop gracefully…
php bin/console messenger-auto-scale:shutdown
# …or only those of a host (see the "Host" column of messenger-auto-scale:pool:status)
php bin/console messenger-auto-scale:shutdown --host=web-1
```

A shutdown request only stops the supervisors started before it: restarting them afterwards just works.

To know whether a machine or container can be stopped without interrupting a message:

```bash
php bin/console messenger-auto-scale:drain-status --json
# {"safe_to_stop":false,"busy_workers":2,"busy_pids":[418,431],"error":null}
```

Exit code: `0` safe to stop, `1` busy, `2` unknown (treat it as busy). It only reads the local `busy_dir`, so the
answer is about the current machine/container.

## Deployment

Run `messenger-auto-scale:consume` under a process manager, and give it **a stop timeout at least as long as your
`stop_deadline`** (otherwise the process manager kills everything first).

**Generate the configuration** of systemd or supervisord for your application: the stop timeout is the longest
`stop_deadline` of your pools plus 30 seconds (infinite when a pool waits indefinitely). It prints the configuration,
or writes it with `--output`, and never installs anything; the installation steps are printed on the error output.

```bash
php bin/console messenger-auto-scale:setup systemd --user=www-data --app-env=prod
php bin/console messenger-auto-scale:setup systemd --user=www-data --output=/etc/systemd/system/messenger-auto-scale.service
php bin/console messenger-auto-scale:setup supervisord --output=/etc/supervisor/conf.d/messenger-auto-scale.conf
```

Options: `--name` (of the service or program), `--user` (default: the current user), `--php` (default: the PHP
binary running the command), `--app-env` (default: the current environment), `--force` (overwrite the `--output`
file). Regenerate it when you change the stop deadlines. The essential settings, if you write it yourself:

**supervisord**

```ini
[program:messenger-auto-scale]
command=php /app/bin/console messenger-auto-scale:consume
autorestart=true
stopsignal=TERM
stopwaitsecs=300
```

**systemd**

```ini
[Service]
ExecStart=/usr/bin/php /app/bin/console messenger-auto-scale:consume
Restart=always
KillSignal=SIGTERM
# SIGTERM to the supervisor only: it stops its workers itself.
KillMode=mixed
TimeoutStopSec=300
```

**Docker / Compose**

```yaml
services:
  workers:
    command: ["php", "bin/console", "messenger-auto-scale:consume"]
    stop_grace_period: 5m
```

**Kubernetes**

```yaml
spec:
  terminationGracePeriodSeconds: 300
  containers:
    - name: workers
      command: ["php", "bin/console", "messenger-auto-scale:consume"]
      lifecycle:
        preStop:
          exec:
            # Stop this pod's supervisor, then wait until no worker is handling a message.
            command: ["sh", "-c", "php bin/console messenger-auto-scale:shutdown --host=$(hostname) && until php bin/console messenger-auto-scale:drain-status; do sleep 2; done"]
```

With several hosts, keep their clocks synchronized (shutdown requests compare timestamps) and use a shared
`pool_control_cache` (e.g. Redis).

## Monitoring

```bash
php bin/console messenger-auto-scale:pool:status            # all pools (or: pool:status sales default)
php bin/console messenger-auto-scale:pool:status --poll -i 2 # refresh every 2 seconds
php bin/console messenger-auto-scale:pool:pause sales        # stop the workers of a pool (gracefully) until resumed
php bin/console messenger-auto-scale:pool:resume sales
php bin/console messenger-auto-scale:pool:restart sales      # restart the workers (e.g. after a deployment)
```

**Change the configuration of a pool while it runs** (e.g. to absorb a peak without deploying):

```bash
php bin/console messenger-auto-scale:pool:config                               # show the configuration of the pools
php bin/console messenger-auto-scale:pool:config sales --max-procs=20 --message-rate=50
php bin/console messenger-auto-scale:pool:config sales --min-procs=none          # "none": no limit
php bin/console messenger-auto-scale:pool:config sales --reset                   # back to the configuration of the app
```

Options: `--min-procs`, `--max-procs`, `--message-rate`, `--scale-up-threshold`, `--scale-down-threshold` (seconds).
The override is stored in the shared pool control: the supervisors apply it within a second, and it is kept (also
across their restarts) until `--reset`. For a pool with a `scalers` chain, the values only apply to the options its
scalers leave unset.

The supervisor logs a warning (`pool_uncountable_receivers`) at start when none of the receivers of a pool can count
its messages (transports not implementing `MessageCountAwareInterface`): such a pool always sees empty queues and
never runs more workers than its `min_procs`.

The status shows, per pool: pending messages, workers, status (`running`, `stopping`, `stopped`), whether a stop is
requested, the host of its supervisor, its last update and its configuration. The supervisor updates it at each
heartbeat (`heartbeat_interval`): a pool not updated for 3 heartbeats is shown **`(stale)`** — its supervisor is
probably gone, and the displayed state cannot be trusted.

> The `krak:auto-scale:*` names of krak/symfony-messenger-auto-scale still work as deprecated aliases.

## Alerts

Alerts are events dispatched by the `messenger-auto-scale:alert` command: run it on a cron and listen to the events.

- `Event\PoolBackedUpAlert`: a pool has more pending messages than its `backed_up_alert_threshold`.
- `Event\PoolStaleAlert`: the supervisor of a pool did not update it for 3 heartbeats (probably gone); with the
  time of its last update and its host.
- `Event\WorkersCrashingAlert`: the workers of a pool crashed right after starting 5 times in a row (bad
  configuration, unreachable service…).
- `Event\PoolNotConsumingAlert`: messages are waiting while the pool is not running (stopped, paused, or stale);
  `stopRequested` tells whether it was paused on purpose.

```php
use Codifyo\SymfonyMessengerAutoScale\Event\PoolBackedUpAlert;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class NotifyBackedUpPool
{
    public function __invoke(PoolBackedUpAlert $alert): void
    {
        // $alert->poolName(), $alert->currentNumberOfMessages(), $alert->thresholdLimit()
    }
}
```

Your own alerts: implement `RaiseAlerts` (it is autoconfigured) and yield event objects.

## Events

When an event dispatcher is available (`event_dispatcher` service), the supervisor dispatches events as things
happen, e.g. to feed metrics (Prometheus, StatsD…). They are immutable objects with public readonly properties, in
the `Event` namespace:

| Event | When | Properties |
|---|---|---|
| `PoolScaledEvent` | the number of workers of a pool changed | `poolName`, `previousNumProcs`, `numProcs`, `sizeOfQueues` |
| `WorkerRestartedEvent` | a worker died and is replaced | `poolName`, `pid`, `termination` (exit code, signal), `lifetimeSeconds`, `crashStreak` |
| `WorkerRestartsDelayedEvent` | workers keep crashing: restarts are delayed | `poolName`, `crashStreak`, `delaySeconds` |
| `WorkerForceKilledEvent` | a worker was killed after the `stop_deadline` | `poolName`, `pid`, `stopDeadline` |
| `PoolStoppedEvent` | all the workers of a pool stopped | `poolName` |

```php
use Codifyo\SymfonyMessengerAutoScale\Event\PoolScaledEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class RecordPoolSize
{
    public function __invoke(PoolScaledEvent $event): void
    {
        // $this->gauge->set($event->numProcs, ['pool' => $event->poolName]);
    }
}
```

Listeners run in the supervisor process, between two management iterations: keep them fast.

## Logs

The supervisor logs structured events (channel `messenger_auto_scale` with MonologBundle), with a
`messenger_auto_scale_event` context key: `pool_running` (heartbeat, debug), `pool_scale` (info), `pool_stopping` /
`pool_stopped` (info), `pool_restart_proc` (a worker died: warning, with its exit code and signal),
`pool_restart_delayed` (workers crashing right after starting: warning, error from the 5th crash), `pool_stopping_wait`
and `pool_force_kill` (warning), `pool_uncountable_receivers` (warning), `supervisor_shutdown_requested`,
`supervisor_stop_error`…

## Extension points

**Custom scaler** — implement `AutoScale\AutoScalerFactory` in a service (autoconfigured), then use its type in a
`scalers` chain:

```php
use Codifyo\SymfonyMessengerAutoScale\AutoScale;
use Codifyo\SymfonyMessengerAutoScale\AutoScale\{AutoScaleRequest, AutoScaleResponse, AutoScalerFactory};

final class BusinessHoursScalerFactory implements AutoScalerFactory
{
    public static function getType(): string { return 'business-hours'; }

    public static function isWrapping(): bool { return true; } // adjusts the result of the next scaler

    public static function resolveOptions(array $options): array
    {
        $unknown = array_diff(array_keys($options), ['night_max_procs']);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException('Unknown options: '.implode(', ', $unknown));
        }

        return ['night_max_procs' => $options['night_max_procs'] ?? 1];
    }

    public function create(array $options, ?AutoScale $inner): AutoScale
    {
        return new class($inner, $options['night_max_procs']) implements AutoScale {
            public function __construct(private AutoScale $inner, private int $nightMaxProcs) {}

            public function __invoke(AutoScaleRequest $req): AutoScaleResponse
            {
                $resp = ($this->inner)($req);
                $hour = (int) date('G');

                return $hour >= 8 && $hour < 20 ? $resp : $resp->withExpectedNumProcs(min($resp->expectedNumProcs(), $this->nightMaxProcs));
            }
        };
    }
}
```

```yaml
scalers:
  - { type: business-hours, night_max_procs: 1 }
  - { type: queue-size }
```

**Other services you can replace or use** (by aliasing the interface to your service):

- `AutoScale` — the default scaler of the pools without `scalers`;
- `BusyWorker\BusyWorkerManager` — storage of the busy markers (PID files by default);
- `PoolControlFactory` / `SupervisorControl\SupervisorControl` — shared state and shutdown requests (PSR-6 cache by
  default);
- `RaiseAlerts` — alerts (autoconfigured, tag `messenger_auto_scale.raise_alerts`).

In your tests, `PoolControl\InMemoryPoolControlFactory` keeps the state of the pools in memory (a single process:
the supervisor and the commands must run in the same PHP process), e.g. in `config/services_test.yaml`:

```yaml
services:
  Codifyo\SymfonyMessengerAutoScale\PoolControlFactory: '@Codifyo\SymfonyMessengerAutoScale\PoolControl\InMemoryPoolControlFactory'
```

The processed pools are available as services: `krak.messenger_auto_scale.supervisor_pool_configs`
(`list<SupervisorPoolConfig>`) and `krak.messenger_auto_scale.receiver_to_pool_mapping` (receiver name → pool name).

## Troubleshooting

**A pool never runs more workers than its `min_procs`.**
Its transports cannot count their messages (they do not implement `MessageCountAwareInterface`, like `sync://` or
some custom transports): the supervisor logs a `pool_uncountable_receivers` warning at start. Use a transport that
counts its messages (Redis, Doctrine, AMQP…), or set `min_procs`. Remember that the default scaler starts one worker
per `message_rate` messages: with the default rate (100), 50 pending messages need a single worker.

**`pool:status` shows `stopped` or `(stale)` while the supervisor runs.**
The commands do not see the state written by the supervisor: they must share the same `pool_control_cache`. The
default `cache.app` is a filesystem cache local to the host, whose namespace depends on the project directory and the
environment: run the commands with the same `APP_ENV` in the same project, and use a shared backend (e.g. Redis) when
they run on other hosts or containers. `(stale)` means that the supervisor did not update the pool for 3 heartbeats:
it is stopped, blocked, or writing to another cache.

**Workers keep restarting.**
Each restart is logged (`pool_restart_proc`, with the exit code and signal of the worker). A worker dying less than 10
seconds after its start is considered crashed: the next starts are delayed (up to 60 seconds), an error is logged from
the 5th consecutive crash (`pool_restart_delayed`) and `messenger-auto-scale:alert` raises a `WorkersCrashingAlert`.
Run the worker command by hand to see the error (`php bin/console messenger:consume <receivers> -vv`). A signal 9 often
means that the worker was killed for lack of memory. Keep `--time-limit` and `--limit` high enough for the workers to
live more than 10 seconds.

**A deployment kills the workers in the middle of a message.**
The process manager stopped waiting before the end of the `stop_deadline` (default timeouts: systemd 90 s,
supervisord 10 s, Docker 10 s, Kubernetes 30 s), or it sent the signal to the workers directly. Generate its
configuration with `messenger-auto-scale:setup`, or follow [Deployment](#deployment).

**The workers run the old code after a deployment.**
Like `messenger:consume`, the workers are long-running processes: restart the service (supervisor and workers), or
`messenger-auto-scale:pool:restart` to only restart the workers (the supervisor then keeps its previous configuration).

**"Some receivers were not matched by the pool config" when the container is compiled.**
With `must_match_all_receivers` (the default), every receiver must belong to a pool: list it in a pool, add a pool
with `receivers: "*"`, or disable the option. Failure transports are never matched by glob patterns (they would replay
the failed messages continuously): list them explicitly to consume them.

**SIGTERM or Ctrl+C does not stop the supervisor gracefully.**
Signals are handled with `ext-pcntl`; without it (e.g. on Windows), stop the supervisor with
`messenger-auto-scale:shutdown`, which works everywhere.

## Versioning

This bundle follows [Semantic Versioning](https://semver.org/): no backward compatibility break in minor and patch
releases. The promise covers the configuration, the console commands and their options, the events and their
properties, the `messenger_auto_scale_event` keys of the logs, and the public classes and interfaces, except those in
the `Internal` namespace or marked `@internal`.

- A feature is deprecated in a minor release (with a runtime deprecation and a note in [UPGRADE.md](UPGRADE.md)) and
  removed in the next major release at the earliest.
- The supported PHP and Symfony versions are those tested by the CI. The support of a version that reached its end of
  life upstream may be dropped in a minor release: Composer keeps installing the previous release on it.
- Bug fixes go to the latest minor release. Security issues: see [SECURITY.md](.github/SECURITY.md).

The changes of each release are listed in [CHANGELOG.md](CHANGELOG.md).

## Development

```bash
docker compose up -d                       # PHP 8.4 + Redis + RabbitMQ (PHP_VERSION=8.1 docker compose up -d --build for another version)
docker compose exec php composer install
docker compose exec php composer test      # PHPUnit (the feature tests need Redis and pcntl; AMQP: see CONTRIBUTING)
docker compose exec php composer phpstan   # PHPStan, level max
docker compose exec php composer cs        # PHP-CS-Fixer (composer cs-fix to fix)
```

The CI runs the tests on PHP 8.1 → 8.5 × Symfony 6.4 / 7.4 / 8 (and the lowest dependencies), with the Redis, Doctrine
and AMQP transports, on Linux and Windows, and measures the code coverage. Contributions are
welcome: see [CONTRIBUTING.md](.github/CONTRIBUTING.md).

## Credits

Created by RJ Garcia as [krakphp/symfony-messenger-auto-scale](https://github.com/krakphp/symfony-messenger-auto-scale).
Some features (scalers chains, `queue-unhandled`, busy worker guard, two-phase shutdown, drain status) are inspired by
the [progrupa fork](https://github.com/progrupa/symfony-messenger-auto-scale). Maintained by
[Codifyo](https://github.com/codifyo).

Released under the [MIT license](LICENSE).
