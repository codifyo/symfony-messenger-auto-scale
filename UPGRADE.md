# Upgrade guide

## From `krak/symfony-messenger-auto-scale` 0.1 to `codifyo/symfony-messenger-auto-scale` 1.0

The configuration of krak keeps working: most applications only have to replace the package, the bundle class and
the command names. The PHP API changes only matter if your code uses the classes of the bundle.

### Requirements

- PHP **8.1** or higher.
- Symfony **6.4**, **7.4** or **8.x** (Symfony 4.4, 5.4 and 6.2 are no longer supported).

### Installation

Replace the package:

```bash
composer remove krak/symfony-messenger-auto-scale
composer require codifyo/symfony-messenger-auto-scale
```

and the bundle class in `config/bundles.php`:

```diff
-    Krak\SymfonyMessengerAutoScale\MessengerAutoScaleBundle::class => ['all' => true],
+    Codifyo\SymfonyMessengerAutoScale\MessengerAutoScaleBundle::class => ['all' => true],
```

### Configuration

The `messenger_auto_scale` configuration is **unchanged**: existing configuration files keep working.

New option:

```yaml
messenger_auto_scale:
  # PSR-6 cache pool service used to share the state of the pools (status, number of workers, pause/restart
  # requests) between the supervisor and the console commands. Default: cache.app (same as before).
  pool_control_cache: cache.app
```

#### Receivers of a pool

`receivers` still accepts a glob pattern, and now also a **list of receiver names**:

```yaml
messenger_auto_scale:
  pools:
    sales:
      receivers: [sales_high, sales]   # consumed in this order: the order of the list is the priority
    default:
      receivers: "*"                   # every receiver not taken by a previous pool
```

- A receiver listed by a pool is reserved for it: no other pool can list it and no glob pattern matches it, whatever
  the order of the pools.
- **Failure transports** are no longer matched by glob patterns, and `must_match_all_receivers` does not require a
  pool for them: krak consumed them with a `"*"` pool, replaying failed messages continuously. List one explicitly
  (`receivers: [failed]`) to keep consuming it.
- **Priority**: with a list, the order of the list is the consumption priority. With a glob pattern, the receivers
  are still sorted by the `priority` option of their transport, but this option is **deprecated**: the official
  Messenger transports (Redis, AMQP, Doctrine) reject unknown options, so it only worked with third-party
  transports. List the receivers in priority order instead.
- New validation errors, raised when the container is compiled:
  - `receivers` is required, and must be a non-empty pattern or a non-empty list of names (a missing `receivers`
    used to crash with a `TypeError`);
  - a listed receiver that does not exist;
  - a receiver listed by two pools;
  - a glob pattern that matches no receiver (the pool used to start workers with no receiver to consume).

  The error messages list the available receivers.

#### Scalers (new, optional)

The number of workers of a pool is computed by a scaler. Without `scalers`, nothing changes: the default scaler
(`min-max` → `debounce` → `queue-size`) uses `min_procs`, `max_procs`, `message_rate`, `scale_up_threshold_seconds`
and `scale_down_threshold_seconds` as before.

A pool can configure its own chain instead, **outermost first** (each scaler adjusts the result of the next one; the
last one computes the number of workers):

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

| Type | Role | Options |
|---|---|---|
| `queue-size` | computes: one worker per `message_rate` messages | `message_rate` (default 100) |
| `queue-unhandled` | computes: +1 worker while the queues overflow, -1 when they are empty | `allow_queued` (fixed threshold), `allow_queued_per_worker` (threshold × workers), default 0 |
| `min-max` | wraps: clips to bounds | `min_procs`, `max_procs` (default: no limit) |
| `debounce` | wraps: applies a scale up/down only once needed for a while | `scale_up_threshold_seconds` (default 5), `scale_down_threshold_seconds` (default 60) |

- `scalers` cannot be combined with the legacy keys above in the same pool.
- The chains are validated when the container is compiled: known type, known and valid options, wrapping scalers
  first and exactly one computing scaler last.
- **Custom scalers**: implement `Codifyo\SymfonyMessengerAutoScale\AutoScale\AutoScalerFactory` (type, options
  validation, creation) in a service; it is registered automatically and usable as `{ type: your-type }`.
- The built-in scalers accept their options in the constructor (`QueueSizeMessageRateAutoScale($messageRate)`,
  `MinMaxClipAutoScale($inner, $min, $max)`, `DebouncingAutoScale($inner, $up, $down)`); `null` keeps reading the
  pool config as before.

### Console commands

The commands are renamed; the old names remain as **deprecated aliases** (they print a warning and trigger a
deprecation) and will be removed in 2.0. Update your process manager configuration (supervisord, systemd, Docker,
cron…):

| 0.1 | 1.0 |
|---|---|
| `krak:auto-scale:consume` | `messenger-auto-scale:consume` |
| `krak:auto-scale:alert` | `messenger-auto-scale:alert` |
| `krak:auto-scale:pool:status` | `messenger-auto-scale:pool:status` |
| `krak:auto-scale:pool:pause` | `messenger-auto-scale:pool:pause` |
| `krak:auto-scale:pool:resume` | `messenger-auto-scale:pool:resume` |
| `krak:auto-scale:pool:restart` | `messenger-auto-scale:pool:restart` |

New commands: `messenger-auto-scale:pool:config` (change the configuration of a pool while it runs),
`messenger-auto-scale:shutdown` and `messenger-auto-scale:drain-status` (see [Graceful shutdown](#graceful-shutdown-new)),
`messenger-auto-scale:setup` (generates the systemd or supervisord configuration of the supervisor).

### Workers and signals

- The workers are started with the PHP binary of the supervisor: `php bin/console messenger:consume …` instead of
  `bin/console messenger:consume …`. The console no longer needs the executable bit, and it works on Windows.
- `ext-pcntl` is now optional. With it, SIGTERM / SIGINT stop the workers gracefully as before. Without it, Ctrl+C is
  handled on Windows; elsewhere a warning is logged at startup and the workers are not stopped when the supervisor is
  killed, so keep `ext-pcntl` installed in production.

### Graceful shutdown (new)

Workers are now stopped gracefully, without blocking the supervisor: they receive SIGTERM and a `messenger:consume`
worker finishes the message it is handling before exiting (krak stopped each worker in turn, waiting 10 seconds before
killing it, even in the middle of a message).

- **`stop_deadline`** (per pool, seconds): how long to wait for the workers to finish their message when the pool
  stops, before killing them. Not set or `~`: wait indefinitely (default); `0`: kill them immediately. Align it with
  the grace period of your process manager (Docker `stop_grace_period`, 10 s by default; Kubernetes
  `terminationGracePeriodSeconds`, 30 s by default), which kills everything after it.
- When the supervisor stops, all the workers of all the pools are asked to stop at once, and the stop deadlines of the
  pools run in parallel.
- When scaling down, the supervisor stops an **idle worker** first. Workers mark themselves busy while they handle a
  message (a `WorkerBusyGuard` event subscriber, registered automatically), in files of a local directory:

  ```yaml
  messenger_auto_scale:
    busy_dir: '%kernel.project_dir%/var/messenger-auto-scale'   # default
    busy_file_prefix: 'messenger-busy-'                          # default
  ```

  The storage can be replaced by aliasing `Codifyo\SymfonyMessengerAutoScale\BusyWorker\BusyWorkerManager` to your own
  implementation. `ext-posix` (or `/proc`) is used to ignore the markers of workers that are gone.
- New command **`messenger-auto-scale:shutdown [--host=<hostname>]`**: asks the running supervisors (all of them, or
  those of a host) to stop gracefully, through the cache of the pools. Supervisors started after the request are not
  affected. `messenger-auto-scale:pool:status` shows the host of the supervisor of each pool. The hosts compare
  timestamps: keep their clocks synchronized.
- New command **`messenger-auto-scale:drain-status [--json]`**: tells whether a worker of this machine/container is
  handling a message. Exit code `0`: safe to stop, `1`: busy, `2`: unknown (treat it as busy). Useful in a Kubernetes
  `preStop` hook.
- After a restart (`pool:restart`) or a pause, the pool waits for its workers to finish their message before starting
  new ones, and its status is updated as soon as it runs again (it used to stay `stopped` until the next heartbeat).

### Crashing workers

A worker dying less than 10 seconds after its start is considered crashed. After the first crash, the pool waits 1, 2,
4… up to 60 seconds before starting workers again (krak restarted them every second, in a loop); from the 5th
consecutive crash, an error is logged (`pool_restart_delayed`) and `messenger-auto-scale:alert` raises a
`WorkersCrashingAlert`.

### Logs

- Log levels: heartbeats (`pool_running`) are logged at `debug` level, worker restarts (`pool_restart_proc`) at
  `warning` level, the other events stay at `info` level.
- `pool_restart_proc` events have a `termination` context: `exit_code`, `signal` and `lifetime_seconds` of the worker
  that died.
- The event of a stopped pool is now `pool_stopped` (it was `stopped`, without the pool context), consistent with
  `pool_stopping`.

### Deployment

The state of the pools stored in the cache by 0.1 cannot be read by 1.0 (the classes were renamed). Stop the
supervisors before deploying 1.0; the state is rebuilt on start. Pause requests made with 0.1 are lost.

### PHP API

Only relevant if your code uses the classes of the bundle (custom auto scale, pool control, process manager, alerts…).

- **Namespace**: `Krak\SymfonyMessengerAutoScale\` becomes `Codifyo\SymfonyMessengerAutoScale\`.
- **`PoolStatus` is an enum**:

  | 0.1 | 1.0 |
  |---|---|
  | `PoolStatus::running()`, `stopped()`, `paused()`, `stopping()` | `PoolStatus::Running`, `Stopped`, `Paused`, `Stopping` |
  | `$status->value()`, `(string) $status` | `$status->value` |
  | `$status == PoolStatus::running()` | `$status === PoolStatus::Running` |

- **PSR-6 pool control**: `PoolControl\PsrSimpleCachePoolControl` and `PoolControl\PsrSimpleCachePoolControlFactory`
  (PSR-16) are replaced with `PoolControl\CachePoolControl` and `PoolControl\CachePoolControlFactory`, which take a
  `Psr\Cache\CacheItemPoolInterface`.
- **`ProcessManager`** has native types and a template for the process reference:
  `createProcess(): mixed`, `killProcess(mixed $processRef): void`, `isProcessRunning(mixed $processRef): bool`,
  `getPid(mixed $processRef): ?int`, and a new method
  `getTerminationDetails(mixed $processRef): ProcessManager\TerminationDetails`, plus
  `terminateProcess(mixed $processRef): void` (graceful, non-blocking) and `forceKillProcess(mixed $processRef): void`.
- **`PoolControl`** gets `getHost(): ?string` (host of the supervisor that last updated the pool) and
  `getLastUpdateTime(): ?float` and `getCrashStreak(): int`, `PoolControl\WorkerPoolControl` gets
  `updateCrashStreak(int)`; `PoolControl\PoolHealth::isStale()` tells whether the state of a pool is stale. Custom
  pool controls must implement them.
- **`Supervisor`** and **`WorkerPool`** take optional collaborators for the new features (`BusyWorkerManager`,
  `SupervisorControl`, PSR-14 `EventDispatcherInterface`); `WorkerPool::stop()` is complemented by `beginStop()` /
  `awaitStopped()`.
- **`EventLogger::logEvent()`** takes an optional log level (default `info`).
- **`ProcessManager\MockProcessManager`** was a test helper and is no longer part of the package.
- **`EventLogger`** no longer extends `Psr\Log\AbstractLogger` (incompatible with psr/log 2 and 3): it wraps a logger.
- **`PoolConfig`** gets typed accessors for its extra options: `workerCommand()`, `workerCommandOptions()`,
  `heartbeatInterval()`, `backedUpAlertThreshold()`.
- `declare(strict_types=1)`, typed and `readonly` properties and native return types everywhere: scalar arguments are
  no longer coerced (e.g. a string passed where an `int` is expected throws a `TypeError`).

### Bug fixes

- A pool without `min_procs` or `max_procs` no longer crashes the supervisor: a missing bound means "no limit".
- The supervisor always stops its workers before exiting, also when managing a pool fails (e.g. Redis unreachable):
  it used to exit and leave the workers running as orphan processes. Workers are stopped before the shared pool
  state is updated, so a failing cache cannot prevent it either.
- `sync://` transports are no longer considered as receivers to consume.
- `symfony/process`, `symfony/cache` and `psr/simple-cache` were used without being required; the dependencies of
  the package are now complete (and PSR-16 is no longer needed).
