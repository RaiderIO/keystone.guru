<?php

namespace Tests\Unit\Tests\Tier;

use App\Models\GameVersion\GameVersion;
use App\Models\Tags\TagCategory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mockery;
use Mockery\Exception\InvalidCountException;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\NeedsFullApplication;
use Tests\TestCase;
use Tests\Tier\LightApplication;
use Tests\Tier\LightConnection;
use Tests\Tier\NeedsFullApplicationException;
use Tests\Tier\Tier;
use Throwable;

/**
 * Light and full tests in one class. Both check what the other could have left behind and then leave behind what they
 * can; the data sets put each before and after the other in the default order, and any order has to pass.
 */
#[Group('TestTier')]
#[NeedsFullApplication('It checks the switch between the tiers')]
final class TierSwitchingTest extends TestCase
{
    #[Test]
    #[Group(Tier::LIGHT)]
    #[DataProvider('roundProvider')]
    public function lightTest_givenAnyTestBeforeIt_runsOnACleanLightApplication(): void
    {
        // Assert
        $this->assertInstanceOf(LightApplication::class, $this->app);
        $this->assertInstanceOf(LightApplication::class, DB::getFacadeApplication());
        $this->assertInstanceOf(LightConnection::class, new GameVersion()->getConnection());
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertNull(config('tinker'), 'A light test reads the config files, not the snapshot of a full test');
        $this->assertProcessStateIsClean();

        $this->leaveProcessStateBehind();
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('roundProvider')]
    public function fullTest_givenAnyTestBeforeIt_runsOnACleanBootedApplication(): void
    {
        // Assert
        $this->assertNotInstanceOf(LightApplication::class, $this->app);
        $this->assertTrue($this->app->isBooted());
        $this->assertSame($this->app, app());
        $this->assertTrue(Route::has('home'));
        $this->assertNotNull(config('tinker'), 'A config key only a package provider merges in');
        $this->assertSame(MySqlConnection::class, new GameVersion()->getConnection()::class);
        $this->assertTrue(GameVersion::query()->exists());
        $this->assertProcessStateIsClean();

        $this->leaveProcessStateBehind();
    }

    /**
     * @return array<string, array{}>
     */
    public static function roundProvider(): array
    {
        return ['first' => [], 'second' => []];
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[RunInSeparateProcess]
    public function createApplication_givenAFullTestInASeparateProcess_returnsTheBootedApplication(): void
    {
        // Assert
        $this->assertNotInstanceOf(LightApplication::class, $this->app);
        $this->assertTrue($this->app->isBooted());
    }

    #[Test]
    #[Group(Tier::LIGHT)]
    public function setUp_givenALightTestFirstInTheProcess_leavesTheSnapshotsToTheFirstFullTest(): void
    {
        // Arrange
        $config = CachedState::$cachedConfig ?? null;
        $routes = CachedState::$cachedRoutes ?? null;

        CachedState::$cachedConfig = null;
        CachedState::$cachedRoutes = null;

        try {
            // Act
            $this->tearDown();
            $this->setUp();

            // Assert
            $this->assertNull(CachedState::$cachedConfig);
            $this->assertNull(CachedState::$cachedRoutes);
        } finally {
            CachedState::$cachedConfig = $config;
            CachedState::$cachedRoutes = $routes;
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function tearDown_givenAFullTestInAMixedClassThatLeaksARow_failsTheTest(): void
    {
        // Arrange
        $key = 'tier-switching-test';
        TagCategory::query()->insert(['key' => $key, 'model_class' => self::class]);

        // Act
        $failure = $this->thrownBy(fn() => $this->tearDown());

        // PHPUnit tears this test down once more; the row is gone before that one counts
        $this->setUp();
        TagCategory::query()->where('key', $key)->delete();
        $this->snapshotRowCountsForLeakGuard();

        // Assert
        $this->assertInstanceOf(AssertionFailedError::class, $failure);
        $this->assertStringContainsString('tag_categories +1', $failure->getMessage());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function setUp_givenARefusalLeftByATearDownThatThrewEarlier_forgetsIt(): void
    {
        // Arrange
        Mockery::mock(GameVersion::class)->shouldReceive('fresh')->once();
        NeedsFullApplicationException::refuse('a tier');
        $thrown = $this->thrownBy(fn() => $this->tearDown());

        // Act
        $this->setUp();

        // Assert
        $this->assertInstanceOf(InvalidCountException::class, $thrown);
        $this->assertSame([], NeedsFullApplicationException::takeRaised());
    }

    /**
     * @param Closure(): mixed $act
     */
    private function thrownBy(Closure $act): ?Throwable
    {
        try {
            $act();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function assertProcessStateIsClean(): void
    {
        $this->assertFalse($this->app->bound('tier.binding'));
        $this->assertNull(config('tier.key'));
        $this->assertSame('UTC', date_default_timezone_get());

        $yesterday = Carbon::now()->subDay();
        $this->assertSame(date('Y'), $yesterday->copy()->addDay()->format('Y'), 'The test time of another test is still set');
        $this->assertSame('1 day ago', $yesterday->diffForHumans());
        $this->assertSame('1 day ago', CarbonImmutable::now()->subDay()->diffForHumans());
        $this->assertSame('1 day', CarbonInterval::day()->forHumans());
    }

    private function leaveProcessStateBehind(): void
    {
        $this->app->instance('tier.binding', true);
        config(['tier.key' => true]);
        date_default_timezone_set('Asia/Tokyo');
        Carbon::setLocale('de');
        Carbon::setTestNow('2001-01-01');
        Model::preventLazyLoading(false);
        Model::unsetConnectionResolver();
    }
}
