<?php

namespace Tests\Traits;

use App\Models\AffixGroup\AffixGroup;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Expansion;
use App\Models\Floor\Floor;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\MapIconType;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Patreon\PatreonBenefit;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Models\Spell\Spell;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\User;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\ConfigurationUrlParser;
use PDO;
use PDOException;
use PHPUnit\Event\Facade as EventFacade;
use RuntimeException;
use WeakMap;

/**
 * Compares the row counts of the tables tests most often pollute before and after every test, and reports the
 * test that left a difference behind. The test database persists between tests and between runs, so a row a test
 * does not delete is read by every later test as if it were seeded.
 *
 * The counts read after one test are the "before" of the next, and a test during which Laravel opened no database
 * connection is not counted at all. The price: a row left behind outside Laravel's connections (a raw PDO, a
 * subprocess) or between two tests (tearDownAfterClass(), code after parent::tearDown()) is still reported, but on
 * the next test that touches the database, not on the one that caused it. When the named test cannot have made the
 * row, look at the tests before it. A light test (Tests\Tier\Tier) cannot query and takes no part in this.
 *
 * TEST_LEAK_GUARD selects what a difference does: `fail` (the default) fails the test, `warn` attaches a PHPUnit
 * warning to it instead, `off` skips the check.
 */
trait DetectsLeakedRows
{
    private const string LEAK_GUARD_OFF = 'off';

    private const string LEAK_GUARD_WARN = 'warn';

    private const string LEAK_GUARD_FAIL = 'fail';

    /**
     * Counted in full. Every table here is small enough that the count is a fraction of a millisecond.
     *
     * @var array<string, array<int, class-string>>
     */
    private const array LEAK_GUARD_COUNTED_TABLES = [
        'phpunit' => [
            User::class, Team::class, DungeonRoute::class, DungeonRouteThumbnail::class, Season::class,
            SeasonDungeon::class, Dungeon::class, MappingVersion::class, Expansion::class, GameVersion::class,
            GameServerRegion::class, Floor::class, AffixGroup::class, Role::class, Tag::class, TagCategory::class,
            PatreonBenefit::class, MapIconType::class, PublishedState::class, Npc::class,
            TeamLineup::class, TeamLineupSlot::class, TeamAssignedRoute::class,
        ],
        'combatlog' => [
            ChallengeModeRun::class, ChallengeModeRunData::class, CombatLogRouteEnemyFailure::class,
            CombatLogNpcEvent::class, CombatLogSpellEvent::class, ParsedCombatLog::class,
        ],
    ];

    /**
     * Too large to count in full on every test; only rows above the id the process started with are counted, so a
     * row a test inserts still shows while the tens of thousands of seeded rows cost a single index range scan.
     *
     * @var array<string, array<int, class-string>>
     */
    private const array LEAK_GUARD_APPENDED_TABLES = [
        'phpunit' => [Enemy::class, EnemyPack::class, Spell::class, NpcEnemyForces::class],
    ];

    /**
     * Seeded rows a test may flip rather than create, counted by the state a fresh seed never has: label => the
     * model and the where clause its rows are counted by.
     *
     * @var array<string, array<string, array{0: class-string, 1: string}>>
     */
    private const array LEAK_GUARD_PREDICATES = [
        'phpunit' => [
            'dungeons where active = 0'    => [Dungeon::class, '`active` = 0'],
            'seasons parked at 2999-01-01' => [Season::class, '`start` >= \'2999-01-01\''],
        ],
    ];

    /**
     * Seconds a count waits for a table lock that a test left behind; MySQL's default of a year would hang the suite.
     */
    private const int LEAK_GUARD_LOCK_WAIT_SECONDS = 60;

    private const string LEAK_GUARD_SEPARATE_PROCESS_MARKER = 'TEST_LEAK_GUARD_SEPARATE_PROCESS_MARKER';

    /** @var array<string, int> Per process: the highest id each appended table had when the first test ran */
    private static array $leakGuardBaselineIds = [];

    /** @var array<class-string<Model>, string> */
    private static array $leakGuardTableNames = [];

    /**
     * Per process, and never a connection a test can reach: a transaction left open on one of those would pin the
     * counts to its snapshot. Each count here is a transaction of its own.
     *
     * @var array<string, PDO>
     */
    private static array $leakGuardPdos = [];

    /** @var array<string, array<string, mixed>> */
    private static array $leakGuardConfigs = [];

    /** @var array<string, int>|null What the last test left; null when that is unknown and has to be read */
    private static ?array $leakGuardChainedCounts = null;

    private static bool $leakGuardConnectionOpened = false;

    /** @var WeakMap<PDO, true>|null Every PDO Laravel opened that something still holds */
    private static ?WeakMap $leakGuardOpenPdos = null;

    private static ?Closure $leakGuardConnectionResolver = null;

    /** @var array<string, int> */
    private array $leakGuardCountsBefore = [];

    private string $leakGuardMode = self::LEAK_GUARD_FAIL;

    /**
     * Call before the application is created. Takes the counts out of the chain, so that a test which never gets to
     * reportLeakedRows() (its setUp() or tearDown() threw) leaves none and the next test reads its own.
     *
     * @return array<string, int>|null
     */
    protected function takeChainedRowCounts(): ?array
    {
        self::watchConnectionsForLeakGuard();

        $counts                       = self::$leakGuardChainedCounts;
        self::$leakGuardChainedCounts = null;

        return $this->separateProcessRanSinceLastTest() ? null : $counts;
    }

    /**
     * Call at the end of setUp(), once every connection points at its test schema. Without counts, or when the
     * connections moved to another schema, they are read here.
     *
     * @param array<string, int>|null $chainedCounts
     */
    protected function snapshotRowCountsForLeakGuard(?array $chainedCounts = null): void
    {
        $this->leakGuardCountsBefore = [];
        $this->leakGuardMode         = self::resolveLeakGuardMode();
        if ($this->leakGuardMode === self::LEAK_GUARD_OFF) {
            return;
        }

        $configs = [];
        foreach (array_keys(self::LEAK_GUARD_COUNTED_TABLES) as $connection) {
            $configs[$connection] = new ConfigurationUrlParser()->parseConfiguration(
                config(sprintf('database.connections.%s', $connection)),
            );
        }

        if ($configs !== self::$leakGuardConfigs) {
            self::$leakGuardConfigs     = $configs;
            self::$leakGuardPdos        = [];
            self::$leakGuardBaselineIds = [];
            $chainedCounts              = null;
        }

        $this->leakGuardCountsBefore = $chainedCounts ?? self::readRowCountsForLeakGuard();
    }

    /**
     * Call after parent::tearDown(): every cleanup a test registers, in a finally, its own tearDown() or a
     * beforeApplicationDestroyed() callback, has run by then.
     */
    protected function reportLeakedRows(): void
    {
        if ($this->leakGuardMode === self::LEAK_GUARD_OFF || $this->leakGuardCountsBefore === []) {
            return;
        }

        $countsBefore                = $this->leakGuardCountsBefore;
        $this->leakGuardCountsBefore = [];

        if (!self::databaseWasTouched()) {
            self::$leakGuardChainedCounts = $countsBefore;

            return;
        }

        $countsAfter                     = self::readRowCountsForLeakGuard();
        self::$leakGuardChainedCounts    = $countsAfter;
        self::$leakGuardConnectionOpened = false;

        $differences = [];
        foreach ($countsAfter as $key => $countAfter) {
            $delta = $countAfter - ($countsBefore[$key] ?? 0);
            if ($delta !== 0) {
                $differences[] = sprintf('%s %+d', $key, $delta);
            }
        }

        if ($differences === []) {
            return;
        }

        $message = sprintf(
            'Test left rows behind in the test database (before -> after): %s. Delete what the test created in a finally, and restore any seeded row it changed. If this test cannot have made them, a test before it did: outside Laravel\'s connections, or after its tearDown().',
            implode(', ', $differences),
        );

        if ($this->leakGuardMode === self::LEAK_GUARD_FAIL) {
            $this->fail($message);
        }

        EventFacade::emitter()->testTriggeredPhpunitWarning($this->valueObjectForEvents(), $message);
    }

    /**
     * Connection::resolverFor() is static, so it sees the connections of every application, also of one the test
     * swapped or flushed. A PDO that outlives its test can be written through without being opened again.
     */
    private static function databaseWasTouched(): bool
    {
        return self::$leakGuardConnectionOpened
            || count(self::$leakGuardOpenPdos ?? []) > 0
            || Connection::getResolver('mysql') !== self::$leakGuardConnectionResolver;
    }

    private static function watchConnectionsForLeakGuard(): void
    {
        $openPdos = self::$leakGuardOpenPdos ??= new WeakMap();

        self::$leakGuardConnectionResolver ??= static fn(
            PDO|Closure $pdo,
            string      $database,
            string      $prefix,
            array       $config,
        ): MySqlConnection => new MySqlConnection(static function () use ($pdo, $openPdos): PDO {
            self::$leakGuardConnectionOpened = true;

            $opened            = $pdo instanceof Closure ? $pdo() : $pdo;
            $openPdos[$opened] = true;

            return $opened;
        }, $database, $prefix, $config);

        Connection::resolverFor('mysql', self::$leakGuardConnectionResolver);
    }

    /**
     * A #[RunInSeparateProcess] test counts in its own process, which PHPUnit starts with this one's environment. It
     * leaves a file there, since nothing in this process runs for such a test.
     */
    private function separateProcessRanSinceLastTest(): bool
    {
        $marker = getenv(self::LEAK_GUARD_SEPARATE_PROCESS_MARKER);

        if ($this->isInIsolation()) {
            if ($marker !== false) {
                touch($marker);
            }

            return false;
        }

        if ($marker === false) {
            putenv(sprintf(
                '%s=%s/leak_guard_%s',
                self::LEAK_GUARD_SEPARATE_PROCESS_MARKER,
                sys_get_temp_dir(),
                bin2hex(random_bytes(8)),
            ));

            return false;
        }

        return is_file($marker) && unlink($marker);
    }

    /**
     * One round trip per connection: every count is a scalar subquery in the same select.
     *
     * @return array<string, int>
     */
    private static function readRowCountsForLeakGuard(): array
    {
        self::readBaselineIdsForLeakGuard();

        $counts = [];

        foreach (array_keys(self::LEAK_GUARD_COUNTED_TABLES) as $connection) {
            $columns = [];

            foreach (self::LEAK_GUARD_COUNTED_TABLES[$connection] as $modelClass) {
                $table = self::leakGuardTableName($modelClass);

                $columns[sprintf('%s.%s', $connection, $table)] = sprintf('(select count(*) from `%s`)', $table);
            }

            foreach (self::LEAK_GUARD_APPENDED_TABLES[$connection] ?? [] as $modelClass) {
                $table         = self::leakGuardTableName($modelClass);
                $key           = sprintf('%s.%s', $connection, $table);
                $columns[$key] = sprintf('(select count(*) from `%s` where `id` > %d)', $table, self::$leakGuardBaselineIds[$key]);
            }

            foreach (self::LEAK_GUARD_PREDICATES[$connection] ?? [] as $label => [$modelClass, $where]) {
                $columns[sprintf('%s: %s', $connection, $label)] = sprintf(
                    '(select count(*) from `%s` where %s)',
                    self::leakGuardTableName($modelClass),
                    $where,
                );
            }

            $select = [];
            $index  = 0;
            foreach ($columns as $sql) {
                $select[] = sprintf('%s as `c%d`', $sql, $index++);
            }

            $row = self::leakGuardRow($connection, sprintf('select %s', implode(', ', $select)));

            $index = 0;
            foreach (array_keys($columns) as $key) {
                $counts[$key] = (int)$row[$index++];
            }
        }

        return $counts;
    }

    private static function readBaselineIdsForLeakGuard(): void
    {
        foreach (self::LEAK_GUARD_APPENDED_TABLES as $connection => $modelClasses) {
            foreach ($modelClasses as $modelClass) {
                $table = self::leakGuardTableName($modelClass);

                self::$leakGuardBaselineIds[sprintf('%s.%s', $connection, $table)] ??= (int)self::leakGuardRow(
                    $connection,
                    sprintf('select coalesce(max(`id`), 0) from `%s`', $table),
                )[0];
            }
        }
    }

    /**
     * @return array<int, mixed>
     */
    private static function leakGuardRow(string $connection, string $sql): array
    {
        try {
            return self::fetchLeakGuardRow($connection, $sql);
        } catch (PDOException $e) {
            unset(self::$leakGuardPdos[$connection]);

            // The server closes a connection that idles past wait_timeout
            if (!new LostConnectionDetector()->causedByLostConnection($e)) {
                throw $e;
            }

            return self::fetchLeakGuardRow($connection, $sql);
        }
    }

    /**
     * @return array<int, mixed>
     */
    private static function fetchLeakGuardRow(string $connection, string $sql): array
    {
        $pdo = self::$leakGuardPdos[$connection] ??= self::connectForLeakGuard(self::$leakGuardConfigs[$connection]);

        $statement = $pdo->query($sql);
        $row       = $statement === false ? false : $statement->fetch(PDO::FETCH_NUM);
        if (!is_array($row)) {
            throw new RuntimeException(sprintf('Leak guard query returned no row on connection %s: %s', $connection, $sql));
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function connectForLeakGuard(array $config): PDO
    {
        // Persistent connections are pooled per DSN: this could be handed one a test left a transaction open on
        $config['options'] = [PDO::ATTR_PERSISTENT => false] + ($config['options'] ?? []);

        $pdo = new MySqlConnector()->connect($config);
        $pdo->exec(sprintf('set session lock_wait_timeout = %d', self::LEAK_GUARD_LOCK_WAIT_SECONDS));

        return $pdo;
    }

    /**
     * @param class-string<Model> $modelClass
     */
    private static function leakGuardTableName(string $modelClass): string
    {
        return self::$leakGuardTableNames[$modelClass] ??= new $modelClass()->getTable();
    }

    private static function resolveLeakGuardMode(): string
    {
        $mode = $_SERVER['TEST_LEAK_GUARD'] ?? $_ENV['TEST_LEAK_GUARD'] ?? getenv('TEST_LEAK_GUARD');
        $mode = is_string($mode) ? strtolower(trim($mode)) : '';

        return in_array($mode, [self::LEAK_GUARD_OFF, self::LEAK_GUARD_WARN, self::LEAK_GUARD_FAIL], true)
            ? $mode
            : self::LEAK_GUARD_FAIL;
    }
}
