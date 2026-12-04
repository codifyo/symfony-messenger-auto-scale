# Contributing

Thanks for helping! Bug reports, documentation fixes and pull requests are welcome.

- **Bugs and ideas**: open an [issue](https://github.com/codifyo/symfony-messenger-auto-scale/issues/new/choose). For a
  large change, discuss it in an issue before writing the code.
- **Security issues**: do not open a public issue, see [SECURITY.md](SECURITY.md).

## Development environment

Docker is enough: the image has the PHP extensions the tests need (pcntl, posix, redis, amqp), and Compose starts
Redis and RabbitMQ.

```bash
docker compose up -d                       # PHP 8.4 + Redis + RabbitMQ (PHP_VERSION=8.1 docker compose up -d --build for another version)
docker compose exec php composer install
docker compose exec php composer test      # PHPUnit
docker compose exec php composer phpstan   # PHPStan, level max
docker compose exec php composer cs-fix    # PHP-CS-Fixer
```

Without Docker, you need PHP 8.1+ with `ext-pcntl` and `ext-posix`, and a Redis server on `localhost:6379` (or the
`REDIS_HOST` environment variable) for the feature tests.

`TransportsTest` runs a supervisor end to end on each transport: Redis, Doctrine (SQLite, needs `ext-pdo_sqlite`) and
AMQP (RabbitMQ). A transport whose extension or server is missing is skipped. The AMQP one also needs
`symfony/amqp-messenger`, which is not a dev dependency because it requires `ext-amqp`: install it without committing
it (`composer require --dev symfony/amqp-messenger`, then restore `composer.json`).

## Pull requests

- Target the `main` branch. The CI must pass: tests on PHP 8.1 → 8.5 × Symfony 6.4 / 7.4 / 8 (and the lowest
  dependencies), on Windows, with code coverage and the three transports, PHPStan and the coding standards.
- **Tests**: every fix or feature comes with tests (`tests/Unit` for isolated classes, `tests/Feature` for the bundle,
  the supervisor and real processes). Test methods use the `#[Test]` attribute and `snake_case` names describing the
  behavior.
- **Backward compatibility**: follow the [versioning policy](../README.md#versioning). Deprecate before removing
  (`trigger_deprecation()`), and describe the migration in [UPGRADE.md](../UPGRADE.md).
- **Documentation**: update the [README](../README.md) for any user-facing change, and add a line to the `Unreleased`
  section of [CHANGELOG.md](../CHANGELOG.md).
- **Code style**: PHP-CS-Fixer (`composer cs-fix`), `declare(strict_types=1)`, native types, `final` classes unless
  designed for extension, services declared explicitly in `config/services.yaml`.
- Code, comments, documentation and commit messages are in English.
