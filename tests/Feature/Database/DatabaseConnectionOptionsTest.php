<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Database')]
#[Group(Tier::FULL)]
final class DatabaseConnectionOptionsTest extends TestCase
{
    private const string CONNECTION_NAME = 'database_connection_options_test';

    private const array MYSQL_CONNECTIONS = [
        'mysql',
        'migrate',
        'phpunit',
        'tracker',
        'combatlog',
        'combatlog_phpunit',
        'combatlog_migrate',
    ];

    #[Test]
    public function databaseConfig_givenEmulatePreparesOff_returnsNativePrepares(): void
    {
        // Arrange
        $config = $this->loadDatabaseConfig('false');

        try {
            // Act
            $pdo = $this->connect($config['connections']['phpunit']);

            // Assert
            foreach (self::MYSQL_CONNECTIONS as $connectionName) {
                self::assertArrayNotHasKey(PDO::ATTR_EMULATE_PREPARES, $config['connections'][$connectionName]['options'], $connectionName);
            }

            self::assertFalse((bool)$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        } finally {
            $this->disconnect();
        }
    }

    #[Test]
    public function databaseConfig_givenEmulatePreparesOn_returnsEmulatedPrepares(): void
    {
        // Arrange
        $config = $this->loadDatabaseConfig('true');

        try {
            // Act
            $pdo = $this->connect($config['connections']['phpunit']);

            // Assert
            foreach (self::MYSQL_CONNECTIONS as $connectionName) {
                self::assertTrue($config['connections'][$connectionName]['options'][PDO::ATTR_EMULATE_PREPARES] ?? false, $connectionName);
            }

            self::assertTrue((bool)$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        } finally {
            $this->disconnect();
        }
    }

    #[Test]
    public function databaseConfig_givenEmulatePreparesOn_returnsConnectionRefusingMultipleStatements(): void
    {
        // Arrange
        $config = $this->loadDatabaseConfig('true');

        try {
            $pdo = $this->connect($config['connections']['phpunit']);

            // Act
            $exception = null;

            try {
                $pdo->exec('SELECT 1; SELECT 2');
            } catch (PDOException $e) {
                $exception = $e;
            }

            // Assert
            self::assertInstanceOf(PDOException::class, $exception);
            self::assertStringContainsString('syntax', $exception->getMessage());
            $statement = $pdo->query('SELECT 1');
            self::assertNotFalse($statement);
            self::assertSame(1, (int)$statement->fetchColumn());
        } finally {
            $this->disconnect();
        }
    }

    #[Test]
    public function databaseConfig_givenFailingQueryWithBindings_returnsExceptionMessageWithoutTheBindings(): void
    {
        // Arrange
        $config = $this->loadDatabaseConfig('false');

        try {
            $this->connect($config['connections']['phpunit']);

            // Act
            $exception = null;

            try {
                DB::connection(self::CONNECTION_NAME)->insert(
                    'insert into `query_exception_bindings_missing_table` (`email`) values (?)',
                    ['leaky.user@example.com'],
                );
            } catch (QueryException $e) {
                $exception = $e;
            }

            // Assert
            self::assertInstanceOf(QueryException::class, $exception);
            self::assertStringNotContainsString('leaky.user@example.com', $exception->getMessage());
            self::assertStringContainsString('values (?)', $exception->getMessage());

            foreach (self::MYSQL_CONNECTIONS as $connectionName) {
                self::assertTrue($config['connections'][$connectionName]['mask_bindings_in_exception_messages'] ?? false, $connectionName);
            }
        } finally {
            $this->disconnect();
        }
    }

    /**
     * Evaluates config/database.php with DB_EMULATE_PREPARES set to the given value.
     *
     * @return array{connections: array<string, array<string, mixed>>}
     */
    private function loadDatabaseConfig(string $emulatePrepares): array
    {
        $previousEnv    = $_ENV['DB_EMULATE_PREPARES'] ?? null;
        $previousServer = $_SERVER['DB_EMULATE_PREPARES'] ?? null;
        $previousPutenv = getenv('DB_EMULATE_PREPARES');

        $_ENV['DB_EMULATE_PREPARES']    = $emulatePrepares;
        $_SERVER['DB_EMULATE_PREPARES'] = $emulatePrepares;
        putenv(sprintf('DB_EMULATE_PREPARES=%s', $emulatePrepares));

        try {
            return require base_path('config/database.php');
        } finally {
            if ($previousEnv === null) {
                unset($_ENV['DB_EMULATE_PREPARES']);
            } else {
                $_ENV['DB_EMULATE_PREPARES'] = $previousEnv;
            }

            if ($previousServer === null) {
                unset($_SERVER['DB_EMULATE_PREPARES']);
            } else {
                $_SERVER['DB_EMULATE_PREPARES'] = $previousServer;
            }

            putenv($previousPutenv === false ? 'DB_EMULATE_PREPARES' : sprintf('DB_EMULATE_PREPARES=%s', $previousPutenv));
        }
    }

    /**
     * @param array<string, mixed> $connectionConfig
     */
    private function connect(array $connectionConfig): PDO
    {
        config()->set(sprintf('database.connections.%s', self::CONNECTION_NAME), $connectionConfig);

        return DB::connection(self::CONNECTION_NAME)->getPdo();
    }

    private function disconnect(): void
    {
        DB::purge(self::CONNECTION_NAME);
        config()->set(sprintf('database.connections.%s', self::CONNECTION_NAME), null);
    }
}
