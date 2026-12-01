<?php

namespace Tests\Feature\Database\Migrations;

use App\Console\Commands\Database\Migrate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCases\PublicTestCase;

/**
 * The runtime connections (`mysql`, `combatlog`) are least-privilege - `combatlog` lacks DROP in
 * staging/production (#3963) - so migrations may only ever run on their elevated `*_migrate` counterparts.
 *
 * That is decided by the `--database` the caller passes, which means a migration must not name a connection
 * of its own: `protected $connection`, `Schema::connection()` and `DB::connection()` all override the
 * caller and would silently put the work back on the connection that cannot do it (#4242). Nothing about
 * that failure is visible until a deploy hits the one statement the runtime user lacks the grant for, so it
 * is asserted here across every migration rather than left to review.
 */
#[Group('CombatLog')]
#[Group('MigrationConnection')]
final class MigrationConnectionTest extends PublicTestCase
{
    /** @var array<int, string> The kinds of file that can invoke a migration - anything else is not a caller. */
    private const array CALLER_EXTENSIONS = ['php', 'sh', 'yml', 'yaml'];

    /**
     * The callers the scan below has to keep finding. Without this the assertion is only as strong as the scan:
     * a caller that stops being readable - `sh/worktree.sh` is gitignored agent tooling, a symlink out of the
     * repository that dangles inside the container - drops out of the results silently and takes its assertion
     * with it, leaving a test that passes because it checked nothing.
     *
     * @var array<int, string>
     */
    private const array EXPECTED_COMBAT_LOG_MIGRATION_CALLERS = [
        'app/Console/Commands/Database/Migrate.php',
        'sh/provision-phpunit-db.sh',
        '.github/actions/php-ci-setup/action.yml',
    ];

    /**
     * The `*_legacy` directories are squashed history - nothing runs them, and they are not held to this.
     *
     * @return array<string, array{migrationPath: string}>
     */
    public static function migrations_givenEachOfThem_neverNameANonMigrateConnection_DataProvider(): array
    {
        return [
            'main'       => ['migrationPath' => 'database/migrations'],
            'combat log' => ['migrationPath' => Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--path']],
        ];
    }

    #[Test]
    #[DataProvider('migrations_givenEachOfThem_neverNameANonMigrateConnection_DataProvider')]
    public function migrations_givenEachOfThem_neverNameANonMigrateConnection(string $migrationPath): void
    {
        // Arrange
        $allowedConnections = [
            Migrate::MIGRATE_OPTIONS['--database'],
            Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--database'],
        ];

        $migrations = glob(sprintf('%s/*.php', base_path($migrationPath)));

        // Act & Assert
        $this->assertIsArray($migrations);
        $this->assertNotEmpty($migrations, sprintf('No migrations found in %s', $migrationPath));

        foreach ($migrations as $migration) {
            foreach ($this->getNamedConnections($migration) as $namedConnection) {
                $this->assertContains(
                    $namedConnection,
                    $allowedConnections,
                    sprintf(
                        '%s names the "%s" connection, which is not one a migration may run on (%s). Drop the ' .
                        'connection so it inherits the --database it was invoked with, or name the elevated one.',
                        basename($migration),
                        $namedConnection,
                        implode(', ', $allowedConnections),
                    ),
                );
            }
        }
    }

    /**
     * Both migrate connections have to exist for the options above to resolve to anything at all - a rename in
     * config/database.php that misses the callers would otherwise only surface as a runtime failure.
     */
    #[Test]
    public function migrateConnections_givenTheDatabaseConfig_areAllConfigured(): void
    {
        // Arrange
        // Act
        $connections = config('database.connections');

        // Assert
        $this->assertArrayHasKey(Migrate::MIGRATE_OPTIONS['--database'], $connections);
        $this->assertArrayHasKey(Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--database'], $connections);
    }

    /**
     * Laravel resolves the squashed schema dump by connection name, so on `combatlog_migrate` it looks for a
     * `combatlog_migrate-schema.dump` that has never existed - and its loader guards on is_file() and returns
     * silently, so a missing dump is skipped without an error and the incremental migrations run against an
     * empty database. The explicit `--schema-path` is the only thing standing between that and a `migrate`
     * that looks fine right up until it dies on a table the dump was supposed to have created, so the file it
     * names has to be real.
     */
    #[Test]
    public function combatLogMigrateOptions_givenTheSchemaPath_pointAtAFileThatExists(): void
    {
        // Arrange
        // Act
        $schemaPath = Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--schema-path'];

        // Assert
        $this->assertNotEmpty($schemaPath, 'The combat log migrations must name their schema dump explicitly.');
        $this->assertFileExists(base_path($schemaPath));
    }

    /**
     * The rule above only holds if the callers pass an elevated `--database` in the first place. A caller that keeps
     * its own copy of the options is left on `combatlog` when the others move, and then fails on a DROP migration
     * somewhere nobody would think to look.
     *
     * Scanned across the whole tree rather than asserted on the two commands, because a caller can be a shell
     * script or a CI workflow as easily as a PHP command - `sh/provision-phpunit-db.sh` and the php-ci-setup
     * action both invoke these migrations directly.
     *
     * `sh/worktree.sh` invokes them too but is deliberately not covered: it is gitignored agent tooling that
     * lives in another repository, so the suite cannot read it from here. Its connection is verified by hand.
     */
    #[Test]
    public function combatLogMigrationCallers_givenEachOfThem_useTheElevatedConnection(): void
    {
        // Arrange
        $migrationPath = Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--path'];

        // Act
        $callers = $this->getFilesReferencing($migrationPath);

        // Assert
        foreach (self::EXPECTED_COMBAT_LOG_MIGRATION_CALLERS as $expectedCaller) {
            $this->assertContains(
                $expectedCaller,
                $callers,
                sprintf(
                    'The scan no longer reaches %s, so it is no longer checked for the connection it migrates ' .
                    'on. Either restore it to the scanned directories, or drop it from %s::%s deliberately.',
                    $expectedCaller,
                    class_basename(self::class),
                    'EXPECTED_COMBAT_LOG_MIGRATION_CALLERS',
                ),
            );
        }

        foreach ($callers as $caller) {
            $callerContents = file_get_contents($caller);
            $this->assertIsString($callerContents);
            $this->assertDoesNotMatchRegularExpression(
                // --database=combatlog / '--database' => 'combatlog', but not the combatlog_migrate that is fine
                '/--database\'?\s*(?:=>|=)\s*\'?combatlog(?![_\w])/',
                $callerContents,
                sprintf(
                    '%s runs the combat log migrations on the least-privilege "combatlog" connection; it must use ' .
                    '"%s" (Migrate::COMBAT_LOG_MIGRATE_OPTIONS).',
                    $caller,
                    Migrate::COMBAT_LOG_MIGRATE_OPTIONS['--database'],
                ),
            );
        }
    }

    /**
     * Everything that names the combat log migration path - PHP commands, shell scripts, CI workflows.
     *
     * Scoped to source directories and source extensions on purpose: `docker-compose/` also holds the gitignored
     * MySQL data volumes, tens of gigabytes of them, and walking those took four minutes and died on the first
     * root-owned file. `docker-compose/app` is named directly because the container startup script lives there.
     *
     * @return array<int, string>
     */
    private function getFilesReferencing(string $migrationPath): array
    {
        $callers = [];

        foreach (['app', 'sh', '.github', 'docker-compose/app'] as $directory) {
            $directoryPath = base_path($directory);

            if (!is_dir($directoryPath)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directoryPath, RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($files as $file) {
                /** @var SplFileInfo $file */
                if (!$file->isFile() || !in_array($file->getExtension(), self::CALLER_EXTENSIONS, true)) {
                    continue;
                }

                if (str_contains((string)file_get_contents($file->getPathname()), $migrationPath)) {
                    $callers[] = str_replace(sprintf('%s/', base_path()), '', $file->getPathname());
                }
            }
        }

        return $callers;
    }

    /**
     * Read from the source rather than by requiring the migration: `require` returns `true` rather than the
     * migration the second time a file is loaded in a process, and it would not see a `DB::connection()` buried
     * in a closure at all.
     *
     * @return array<int, string>
     */
    private function getNamedConnections(string $migrationFilePath): array
    {
        $matches           = [];
        $migrationContents = file_get_contents($migrationFilePath);
        $this->assertIsString($migrationContents);

        preg_match_all(
            '/(?:protected\s+\$connection\s*=|(?:Schema|DB)::connection\()\s*[\'"]([^\'"]+)[\'"]/',
            $migrationContents,
            $matches,
        );

        return array_unique($matches[1]);
    }
}
