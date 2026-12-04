# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-12-04

First release of `codifyo/symfony-messenger-auto-scale`, maintained fork of
[krakphp/symfony-messenger-auto-scale](https://github.com/krakphp/symfony-messenger-auto-scale) 0.1.4.
See [UPGRADE.md](UPGRADE.md) to migrate.

### Added

- Support for PHP 8.1 to 8.5 and Symfony 6.4, 7.4 and 8.
- `receivers` accepts a list of receiver names (consumed in this order) in addition to a glob pattern; listed
  receivers are reserved for their pool.
- `scalers` chains per pool, with the `queue-size`, `queue-unhandled` (new incremental scaler), `min-max` and
  `debounce` scalers, and custom scalers through `AutoScale\AutoScalerFactory` (autoconfigured).
- Graceful, non-blocking stops: SIGTERM then wait for the workers to finish their message, `stop_deadline` per pool,
  two-phase shutdown of the supervisor with overlapping deadlines.
- Busy worker guard (`BusyWorker\WorkerBusyGuard`, `BusyWorker\PidFileBusyWorkerManager`, `busy_dir` and
  `busy_file_prefix` options): scaling down stops an idle worker first.
- `messenger-auto-scale:shutdown [--host]` and `messenger-auto-scale:drain-status [--json]` commands.
- `pool_control_cache` option (PSR-6 cache pool of the shared state, `cache.app` by default).
- The host of each pool's supervisor and the time of its last update in `messenger-auto-scale:pool:status`, which
  flags a pool not updated for 3 heartbeats as `(stale)` (`PoolControl\PoolHealth`).
- Growing delay (1 s → 60 s) before restarting workers that crash right after starting, with an error log from the 5th
  consecutive crash.
- Termination details (exit code, signal, lifetime) when a worker dies; log levels by event.
- `messenger-auto-scale:pool:config` command: show or override the configuration of a pool while it runs.
- Alerts `PoolStaleAlert`, `WorkersCrashingAlert` and `PoolNotConsumingAlert`.
- Events dispatched by the supervisor (PSR-14), e.g. for metrics: `PoolScaledEvent`, `WorkerRestartedEvent`,
  `WorkerRestartsDelayedEvent`, `WorkerForceKilledEvent`, `PoolStoppedEvent`.
- Warning (`pool_uncountable_receivers`) when none of the receivers of a pool can count its messages.
- `php_options` and `env` pool options: PHP options and environment variables of the workers.
- `messenger-auto-scale:setup systemd|supervisord` command: generates the service configuration of the supervisor,
  with a stop timeout matching the `stop_deadline` of the pools (printed, or written with `--output`).
- Clear configuration errors at compile time (receivers, scalers).
- `ext-pcntl` is optional (Ctrl+C handled on Windows), workers are started with the PHP binary of the supervisor.

### Changed

- Package `codifyo/symfony-messenger-auto-scale`, namespace `Codifyo\SymfonyMessengerAutoScale`.
- Commands renamed `messenger-auto-scale:*` (the `krak:auto-scale:*` names remain as deprecated aliases).
- Shared state stored in a PSR-6 cache pool (`CachePoolControl`) instead of PSR-16.
- Receivers discovered from the services tagged `messenger.receiver`; `sync://` transports are not receivers anymore.
- Failure transports are no longer matched by glob patterns nor required by `must_match_all_receivers` (list them to
  consume them).
- Modern PHP API: `strict_types`, typed and readonly properties, `PoolStatus` enum, native return types.
- Log event `stopped` renamed `pool_stopped`.

### Deprecated

- Ordering the receivers of a glob pattern with the `priority` option of their transport: list them instead.
- The `krak:auto-scale:*` command names.

### Removed

- Dependencies `krak/schema` (and the dev ones `krak/symfony-messenger-redis`, `nyholm/symfony-bundle-test`,
  `symfony/serializer`, `symfony/property-access`, `psr/simple-cache`).
- `PoolControl\PsrSimpleCachePoolControl` and its factory, `ProcessManager\MockProcessManager` (test helper).
- Support for PHP < 8.1 and Symfony < 6.4.

### Fixed

- A pool without `min_procs` or `max_procs` crashed the supervisor.
- The supervisor could exit without stopping its workers (orphan workers) when managing a pool failed.
- Workers were killed after 10 seconds when scaling down or stopping, even in the middle of a message, and the
  supervisor was blocked meanwhile.
- A missing `receivers` crashed with a `TypeError`; a glob matching no receiver started workers with nothing to
  consume.
- The status of a restarted pool stayed `stopped` until its next heartbeat.
- A `"*"` pool consumed the failure transport, replaying failed messages continuously.
- The status of a pool whose supervisor died stayed `running` forever.
- Workers crashing at startup were restarted every second, in a loop.
- Undeclared dependencies (`symfony/process`, `symfony/framework-bundle`…).

[Unreleased]: https://github.com/codifyo/symfony-messenger-auto-scale/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/codifyo/symfony-messenger-auto-scale/releases/tag/v1.0.0
