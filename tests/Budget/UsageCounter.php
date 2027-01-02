<?php

namespace Tests\Budget;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;

/**
 * Counts the queries and the time of the running test: its fixtures and its cleanup included, the start of a process
 * (the first boot, the migrations) and the leak guard's own queries not.
 *
 * Queries are counted by a callback on the connection and not by a QueryExecuted listener, which Event::fake()
 * silences. The callback is added through the application's own DatabaseManager and not through the static
 * Connection::resolverFor(), which holds one resolver per driver.
 */
final class UsageCounter
{
    private static int $queries = 0;

    private static float $startedAt = 0.0;

    private function __construct()
    {
    }

    public static function watch(Application $app): void
    {
        $databaseManager = $app->make('db');
        foreach ($databaseManager->getConnections() as $connection) {
            self::countQueriesOf($connection);
        }

        $databaseManager->extend(
            'mysql',
            static fn(array $config, string $name): Connection => self::countQueriesOf($app->make('db.factory')->make($config, $name)),
        );
    }

    public static function start(): void
    {
        self::$queries   = 0;
        self::$startedAt = microtime(true);
    }

    public static function queries(): int
    {
        return self::$queries;
    }

    public static function seconds(): float
    {
        return microtime(true) - self::$startedAt;
    }

    private static function countQueriesOf(Connection $connection): Connection
    {
        return $connection->beforeExecuting(static function (): void {
            self::$queries++;
        });
    }
}
