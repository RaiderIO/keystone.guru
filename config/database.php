<?php /** @noinspection PhpComposerExtensionStubsInspection */

use Illuminate\Support\Str;

$mysqlOptions = [];
if (extension_loaded('pdo_mysql')) {
    $mysqlOptions = array_filter([
        PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
    ]);

    // Emulated prepares send each statement in one round trip instead of prepare/execute/close.
    // Multi-statements stay off so client-side quoting can never be turned into stacked queries.
    if (env('DB_EMULATE_PREPARES', false)) {
        $mysqlOptions[PDO::ATTR_EMULATE_PREPARES]       = true;
        $mysqlOptions[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
    }
}

return [

    'connections' => [
        'mysql' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST', '127.0.0.1'),
            'port'           => env('DB_PORT', '3306'),
            'database'       => env('DB_DATABASE', 'forge'),
            'username'       => env('DB_USERNAME', 'forge'),
            'password'       => env('DB_PASSWORD', ''),
            'unix_socket'    => env('DB_SOCKET', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            // A QueryException's message otherwise interpolates every binding, and that message reaches Discord and Sentry
            'mask_bindings_in_exception_messages' => true,
        ],

        'migrate' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST', '127.0.0.1'),
            'port'           => env('DB_PORT', '3306'),
            'database'       => env('DB_DATABASE', 'forge'),
            'username'       => env('DB_MIGRATION_USERNAME', 'forge'),
            'password'       => env('DB_MIGRATION_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],

        'phpunit' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST', '127.0.0.1'),
            'port'           => env('DB_PORT', '3306'),
            'database'       => env('DB_PHPUNIT_DATABASE', 'forge'),
            'username'       => env('DB_PHPUNIT_USERNAME', 'forge'),
            'password'       => env('DB_PHPUNIT_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],

        'tracker' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST', '127.0.0.1'),
            'port'           => env('DB_PORT', '3306'),
            'database'       => env('DB_TRACKER_DATABASE', 'forge'),
            'username'       => env('DB_TRACKER_USERNAME', 'forge'),
            'password'       => env('DB_TRACKER_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],

        'combatlog' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_COMBATLOG_HOST', '127.0.0.1'),
            'port'           => env('DB_COMBATLOG_PORT', '3306'),
            'database'       => env('DB_COMBATLOG_DATABASE', 'forge'),
            'username'       => env('DB_COMBATLOG_USERNAME', 'forge'),
            'password'       => env('DB_COMBATLOG_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],

        // Used only by the test suite, and only when DB_PHPUNIT_COMBATLOG_DATABASE is set:
        // Tests\TestCase then redirects the `combatlog` connection's database here, so tests
        // never read/write the live combatlog schema — its combat-log-derived rows are not
        // recoverable (#4346). Unset, tests keep using the `combatlog` connection as-is
        // (CI and worktrees already point that at a private schema).
        'combatlog_phpunit' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_COMBATLOG_HOST', '127.0.0.1'),
            'port'           => env('DB_COMBATLOG_PORT', '3306'),
            'database'       => env('DB_PHPUNIT_COMBATLOG_DATABASE', ''),
            'username'       => env('DB_COMBATLOG_USERNAME', 'forge'),
            'password'       => env('DB_COMBATLOG_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],

        'combatlog_migrate' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_COMBATLOG_HOST', '127.0.0.1'),
            'port'           => env('DB_COMBATLOG_PORT', '3306'),
            'database'       => env('DB_COMBATLOG_DATABASE', 'forge'),
            'username'       => env('DB_MIGRATION_USERNAME', 'forge'),
            'password'       => env('DB_MIGRATION_PASSWORD', ''),
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => true,
            'engine'         => null,
            'options'        => $mysqlOptions,

            'mask_bindings_in_exception_messages' => true,
        ],
    ],

    'migrations' => [
        'table' => 'migrations',
    ],

    'redis' => [

        'client' => env('REDIS_CLIENT', 'predis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix'  => env(
                'REDIS_PREFIX',
                sprintf(
                    '%s-%s-cache:',
                    Str::slug(env('APP_NAME', 'laravel')),
                    Str::slug(env('APP_TYPE', 'local')),
                ),
            ),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url'          => env('REDIS_URL'),
            'host'         => env('REDIS_HOST', '127.0.0.1'),
            'username'     => env('REDIS_USERNAME'),
            'password'     => env('REDIS_PASSWORD'),
            'port'         => env('REDIS_PORT', '6379'),
            'database'     => env('REDIS_DB', '0'),
            'read_timeout' => 1.0,
            'timeout'      => 1.0,
            'scheme'       => env('REDIS_SCHEME', 'tcp'),
            //            'persistent'   => false, // or true if you use connection pooling
        ],

        'cache' => [
            'url'          => env('REDIS_URL'),
            'host'         => env('REDIS_HOST', '127.0.0.1'),
            'username'     => env('REDIS_USERNAME'),
            'password'     => env('REDIS_PASSWORD'),
            'port'         => env('REDIS_PORT', '6379'),
            'database'     => env('REDIS_CACHE_DB', '1'),
            'read_timeout' => 1.0,
            'timeout'      => 1.0,
            'scheme'       => env('REDIS_SCHEME', 'tcp'),
            //            'persistent'   => false, // or true if you use connection pooling
        ],

        // Dedicated connection for sessions (see SESSION_CONNECTION). Kept on its own database so the
        // redis:clearidlekeys maintenance task - which only scans default/cache - can never
        // delete active sessions and log idle users out.
        'session' => [
            'url'          => env('REDIS_URL'),
            'host'         => env('REDIS_HOST', '127.0.0.1'),
            'username'     => env('REDIS_USERNAME'),
            'password'     => env('REDIS_PASSWORD'),
            'port'         => env('REDIS_PORT', '6379'),
            'database'     => env('REDIS_DB_SESSION', env('REDIS_DB', '0')),
            'read_timeout' => 1.0,
            'timeout'      => 1.0,
            'scheme'       => env('REDIS_SCHEME', 'tcp'),
            //            'persistent'   => false, // or true if you use connection pooling
        ],

    ],

];
