<?php

namespace Tests;

use App\Logging\StructuredLogging;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Event;
use PHPUnit\Metadata\Api\Groups;
use Tests\Attributes\Repeat;
use Tests\Attributes\SlowTest;
use Tests\Tier\LightApplication;
use Tests\Tier\NeedsFullApplicationException;
use Tests\Tier\Tier;
use Tests\Traits\DetectsLeakedRows;
use Tests\Traits\UsesParallelTestToken;

abstract class TestCase extends BaseTestCase
{
    use Bootstrap;
    use DetectsLeakedRows;
    use Shutdown;
    use UsesParallelTestToken;
    use WithCachedConfig {
        setUpWithCachedConfig as private snapshotConfig;
    }
    use WithCachedRoutes {
        setUpWithCachedRoutes as private snapshotRoutes;
    }

    private const float WARN_TEST_DURATION_SECONDS = 1.0;

    private const float MAX_TEST_DURATION_SECONDS = 10.0;

    private float $testStartTime;

    #[\Override]
    public function createApplication(): Application
    {
        return $this->isLightTest() ? LightApplication::forTest() : parent::createApplication();
    }

    /**
     * Switching the acting user stands in for a sign-in, and a real sign-in never carries the previous account's
     * password hash in its session - AuthenticateSession would otherwise sign the new user straight back out.
     *
     * @param string|null $guard
     */
    #[\Override]
    public function be(Authenticatable $user, $guard = null): static
    {
        $this->app['session.store']->forget(sprintf('password_hash_%s', $guard ?? $this->app['auth']->getDefaultDriver()));

        parent::be($user, $guard);

        return $this;
    }

    /**
     * The parent only returns an exit code when console output mocking is switched off, which no test here does.
     *
     * @param string               $command
     * @param array<string, mixed> $parameters
     */
    #[\Override]
    public function artisan($command, $parameters = []): PendingCommand
    {
        // The pending command would only reach the missing kernel later, from its destructor
        if ($this->isLightTest()) {
            throw NeedsFullApplicationException::refuse(sprintf('an Artisan command (%s)', $command));
        }

        $pendingCommand = parent::artisan($command, $parameters);
        if (!$pendingCommand instanceof PendingCommand) {
            throw new \LogicException('Console output mocking is disabled; artisan() returned an exit code');
        }

        return $pendingCommand;
    }

    #[\Override]
    protected function assertPreConditions(): void
    {
        parent::assertPreConditions();

        try {
            $methodReflector  = new \ReflectionMethod($this, $this->name());
            $repeatAttributes = $methodReflector->getAttributes(Repeat::class);
        } catch (\ReflectionException) {
            return;
        }

        if (empty($repeatAttributes)) {
            return;
        }

        /** @var Repeat $repeat */
        $repeat     = $repeatAttributes[0]->newInstance();
        $methodName = $this->name();
        $args       = $this->providedData();

        // Run N-1 extra iterations here; runTest() provides the final one.
        for ($i = 0; $i < $repeat->times - 1; $i++) {
            $this->{$methodName}(...$args);
        }
    }

    #[\Override]
    protected function setUp(): void
    {
        // Left behind by a light test whose tearDown() threw before it got to them
        NeedsFullApplicationException::takeRaised();

        if ($this->isLightTest()) {
            $this->setUpLightTest();

            return;
        }

        $chainedRowCounts = $this->takeChainedRowCounts();

        $parallelTestToken = self::parallelTestToken();
        if ($parallelTestToken !== null) {
            $this->prepareParallelProcessEnvironment($parallelTestToken);
        }

        // The first test of a process snapshots its config and routes in here, and every later application of that
        // process boots from the snapshot: config changed ahead of this call would reach all of them.
        parent::setUp();

        $this->testStartTime = microtime(true);

        // The combatlog connection has no phpunit variant of its own, so in the main checkout
        // tests historically read/wrote the LIVE combatlog schema - whose combat-log-derived rows
        // are not recoverable (#4346). When a dedicated test schema is configured
        // (DB_PHPUNIT_COMBATLOG_DATABASE -> the combatlog_phpunit connection), redirect the
        // combatlog connection to it before any test touches it. Per-test on purpose: the app is
        // rebuilt (and config reset) for every test.
        $phpunitCombatlogDatabase = config('database.connections.combatlog_phpunit.database');
        if (!empty($phpunitCombatlogDatabase)) {
            // url must go too: a configured DB_URL would re-override `database` when the
            // connection is built, silently undoing the isolation
            config([
                'database.connections.combatlog.database' => $phpunitCombatlogDatabase,
                'database.connections.combatlog.url'      => null,
            ]);
            DB::purge('combatlog');
        }

        // After the combatlog redirect above, so the token suffix lands on the phpunit schema name
        if ($parallelTestToken !== null) {
            $this->isolateParallelTestProcess($parallelTestToken);
        }

        $this->resetStructuredLogging();

        // Use a hacky global so that we really only execute this once
        global $initialized;

        if (!$initialized) {
            // Do something once here for _all_ test subclasses.
            $initialized = true;

            $this->bootstrap();

            // The migrate call above builds the Artisan application, constructing every command with the services
            // bound at that point - drop it so the test's own bindings reach the command constructors
            /** @var ConsoleKernel $consoleKernel */
            $consoleKernel = $this->app->make(ConsoleKernelContract::class);
            $consoleKernel->setArtisan(null);
        }

        // Last, so both schemas are the ones the test will actually write to
        $this->snapshotRowCountsForLeakGuard($chainedRowCounts);
    }

    /**
     * Every later full test of the process boots from the config and routes these two take from the running
     * application, and a light one has neither the packages' config nor routes.
     */
    protected function setUpWithCachedConfig(): void
    {
        if (!$this->isLightTest()) {
            $this->snapshotConfig();
        }
    }

    protected function setUpWithCachedRoutes(): void
    {
        if (!$this->isLightTest()) {
            $this->snapshotRoutes();
        }
    }

    /**
     * No schema selection, migration or leak guard: LightConnection refuses every query, so there is nothing to guard.
     */
    private function setUpLightTest(): void
    {
        parent::setUp();

        $this->testStartTime = microtime(true);

        $this->resetStructuredLogging();
    }

    private function resetStructuredLogging(): void
    {
        // StructuredLogging caches config values in statics that survive across tests - a config() change made by a
        // previous test must not leak into this one. enable() is used instead of flushConfigCache() alone because
        // it also resets the $ENABLED latch: a disable() left unwound by some other test would otherwise silence
        // structured logging for the rest of the shard, and the CI leak-guard would then pass for the wrong reason.
        StructuredLogging::enable();

        // An explicit channel is the one input resolveChannel() honours before any of its "am I running tests"
        // checks, so a setChannel() a previous test failed to unwind would send every later test's log lines to
        // that channel. Not folded into flushConfigCache() because that is also called from
        // StructuredLogging::enable(), where clearing a deliberately-set channel would be wrong.
        StructuredLogging::setChannel(null);
    }

    private function isLightTest(): bool
    {
        // PHPUnit does not hand a test its groups in a process of its own
        $groups = $this->groups() ?: new Groups()->groups(static::class, $this->name());

        return Tier::fromGroups($groups) === Tier::LIGHT;
    }

    #[\Override]
    protected function tearDown(): void
    {
        $elapsed = microtime(true) - $this->testStartTime;
        // Reads config, so it has to be answered while the application still exists
        $excludedFromTimingCheck = $this->isExcludedFromTimingCheck();

        // Runs the beforeApplicationDestroyed() callbacks, which is where some cleanup lives
        parent::tearDown();

        $this->reportLeakedRows();

        // PHPUnit drops this when the test itself failed, so it shows when the code under test caught the refusal
        $refusal = NeedsFullApplicationException::takeRaised()[0] ?? null;
        if ($refusal !== null) {
            throw $refusal;
        }

        if ($excludedFromTimingCheck) {
            return;
        }

        if ($elapsed > self::MAX_TEST_DURATION_SECONDS) {
            $this->fail(sprintf(
                'Test took %.2fs, exceeding the %.1fs hard limit.',
                $elapsed,
                self::MAX_TEST_DURATION_SECONDS,
            ));
        } elseif ($elapsed > self::WARN_TEST_DURATION_SECONDS) {
            Event\Facade::emitter()->testTriggeredPhpunitWarning(
                $this->valueObjectForEvents(),
                sprintf(
                    'Test took %.2fs, which exceeds the %.1fs soft limit.',
                    $elapsed,
                    self::WARN_TEST_DURATION_SECONDS,
                ),
            );
        }
    }

    private function isExcludedFromTimingCheck(): bool
    {
        if (!config('app.debug')) {
            return true;
        }

        $classReflector = new \ReflectionClass($this);

        if (!empty($classReflector->getAttributes(SlowTest::class))) {
            return true;
        }

        try {
            $methodReflector = new \ReflectionMethod($this, $this->name());
            if (!empty($methodReflector->getAttributes(SlowTest::class))) {
                return true;
            }
            if (!empty($methodReflector->getAttributes(Repeat::class))) {
                return true;
            }
        } catch (\ReflectionException) {
            // name() may include data provider suffixes — ignore
        }

        return false;
    }

    protected static function currentMappingVersion(Dungeon $dungeon, ?GameVersion $gameVersion = null): MappingVersion
    {
        $mappingVersion = $dungeon->getCurrentMappingVersion($gameVersion, null);
        self::assertNotNull($mappingVersion);

        return $mappingVersion;
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel|null          $model
     * @param  array<string>|string $with
     * @return TModel
     */
    protected static function freshModel(?Model $model, array|string $with = []): Model
    {
        self::assertNotNull($model);
        $freshModel = $model->fresh($with);
        self::assertNotNull($freshModel);

        return $freshModel;
    }

    /**
     * @template TKey of array-key
     * @template TValue
     *
     * @param  Collection<TKey, TValue>|array<TKey, TValue> $items
     * @param  TKey                                         $key
     * @return TValue
     */
    protected static function itemAt(Collection|array $items, int|string $key): mixed
    {
        $item = $items instanceof Collection ? $items->get($key) : ($items[$key] ?? null);
        self::assertNotNull($item, sprintf('No item at key %s', $key));

        return $item;
    }

    //    protected function tearDown(): void
    //    {
    //        parent::tearDown();
    //
    //        global $initialized;
    //
    //        if ($initialized) {
    //            $initialized = false;
    //
    //            $this->shutdown();
    //        }
    //    }
}
