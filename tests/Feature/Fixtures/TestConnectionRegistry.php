<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Feature\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ConnectionRegistry;

/**
 * The "doctrine" service of the Doctrine transport tests (instead of DoctrineBundle): a single SQLite connection to a
 * database file shared by the tests, the supervisor and its workers.
 */
final class TestConnectionRegistry implements ConnectionRegistry
{
    private ?Connection $connection = null;

    public static function databasePath(): string
    {
        return sys_get_temp_dir().'/codifyo-messenger-auto-scale-tests/messenger.sqlite';
    }

    public function getDefaultConnectionName(): string
    {
        return 'default';
    }

    /** @param string|null $name */
    public function getConnection($name = null): Connection
    {
        if (null !== $name && 'default' !== $name) {
            throw new \InvalidArgumentException(\sprintf('Unknown connection "%s".', $name));
        }

        if (null === $this->connection) {
            @mkdir(\dirname(self::databasePath()), 0777, true);
            $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => self::databasePath()]);
        }

        return $this->connection;
    }

    /** @return array<string, Connection> */
    public function getConnections(): array
    {
        return ['default' => $this->getConnection()];
    }

    /** @return array<string, string> */
    public function getConnectionNames(): array
    {
        return ['default' => 'doctrine.dbal.default_connection'];
    }
}
