# Upgrade guide

## From `krak/symfony-messenger-auto-scale` 0.1 to `codifyo/symfony-messenger-auto-scale` 1.0

> **Draft** — 1.0 is not released yet. This guide is completed as the work towards 1.0 progresses.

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
  `getPid(mixed $processRef): ?int`.
- **`ProcessManager\MockProcessManager`** was a test helper and is no longer part of the package.
- **`EventLogger`** no longer extends `Psr\Log\AbstractLogger` (incompatible with psr/log 2 and 3): it wraps a logger.
- **`PoolConfig`** gets typed accessors for its extra options: `workerCommand()`, `workerCommandOptions()`,
  `heartbeatInterval()`, `backedUpAlertThreshold()`.
- `declare(strict_types=1)`, typed and `readonly` properties and native return types everywhere: scalar arguments are
  no longer coerced (e.g. a string passed where an `int` is expected throws a `TypeError`).

### Bug fixes

- A pool without `min_procs` or `max_procs` no longer crashes the supervisor: a missing bound means "no limit".
- `sync://` transports are no longer considered as receivers to consume.
- `symfony/process`, `symfony/cache` and `psr/simple-cache` were used without being required; the dependencies of
  the package are now complete (and PSR-16 is no longer needed).
