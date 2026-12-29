<?php

namespace Tests\Feature\App\Overrides;

use App\Models\Feature\Feature;
use App\Models\User;
use App\Overrides\GuestCachingFeatureDriver;
use App\Service\Cache\CacheService;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature as PennantFeature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Feature')]
#[Group('GuestCachingFeatureDriver')]
#[Group(Tier::FULL)]
final class GuestCachingFeatureDriverTest extends PublicTestCase
{
    private const string FEATURE       = 'guest-caching-feature';
    private const string OTHER_FEATURE = 'other-guest-caching-feature';
    private const string TABLE         = 'features_guest_caching_test';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // A purge of every feature must not reach the real rows: the admin's are the site-wide switches
        DB::statement(sprintf('CREATE TEMPORARY TABLE `%s` LIKE `%s`', self::TABLE, new Feature()->getTable()));
        config(['pennant.stores.database.table' => self::TABLE]);
        PennantFeature::forgetDrivers();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DB::statement(sprintf('DROP TEMPORARY TABLE IF EXISTS `%s`', self::TABLE));
        PennantFeature::forgetDrivers();

        parent::tearDown();
    }

    #[Test]
    public function store_givenTheDatabaseStore_returnsTheGuestCachingDriver(): void
    {
        // Act
        $driver = PennantFeature::store('database')->getDriver();

        // Assert
        $this->assertInstanceOf(GuestCachingFeatureDriver::class, $driver);
    }

    #[Test]
    public function getAll_givenGuestValuesReadBefore_runsNoQuery(): void
    {
        // Arrange
        $this->createDriver(true)->getAll([self::FEATURE => [null], self::OTHER_FEATURE => [null]]);
        $driver = $this->createDriver(false);
        DB::enableQueryLog();

        // Act
        $values = $driver->getAll([self::FEATURE => [null], self::OTHER_FEATURE => [null]]);

        // Assert
        $this->assertSame([self::FEATURE => [true], self::OTHER_FEATURE => [true]], $values);
        $this->assertSame([], DB::getQueryLog());
    }

    #[Test]
    public function getAll_givenAGuestBetweenUsers_returnsEveryValueInTheOrderOfItsScope(): void
    {
        // Arrange
        $driver     = $this->createDriver(false);
        $firstUser  = $this->createUserWithId(1);
        $secondUser = $this->createUserWithId(2);
        $driver->set(self::FEATURE, $firstUser, 'first');
        $driver->set(self::FEATURE, null, 'guest');
        $driver->set(self::FEATURE, $secondUser, 'second');

        // Act
        $values = $driver->getAll([self::FEATURE => [$firstUser, null, $secondUser]]);

        // Assert
        $this->assertSame([self::FEATURE => ['first', 'guest', 'second']], $values);
    }

    #[Test]
    public function get_givenAUser_readsTheStoredValueEveryTime(): void
    {
        // Arrange
        $driver = $this->createDriver(false);
        $user   = $this->createUserWithId(1);
        $driver->set(self::FEATURE, $user, 'old');
        $driver->get(self::FEATURE, $user);
        DB::table(self::TABLE)->update(['value' => '"new"']);

        // Act
        $value = $driver->get(self::FEATURE, $user);

        // Assert
        $this->assertSame('new', $value);
    }

    /**
     * @param Closure(GuestCachingFeatureDriver): void $write
     */
    #[Test]
    #[DataProvider('get_givenAWrite_dataProvider')]
    public function get_givenAWriteAfterTheGuestValueWasCached_returnsTheNewValue(Closure $write): void
    {
        // Arrange - the feature resolves to true from here on, so a removed value reads as true as well
        $driver = $this->createDriver(true);
        $driver->set(self::FEATURE, null, false);
        $this->assertFalse($driver->get(self::FEATURE, null));

        // Act
        $write($driver);

        // Assert
        $this->assertTrue($driver->get(self::FEATURE, null));
    }

    /**
     * @return array<string, array{Closure(GuestCachingFeatureDriver): void}>
     */
    public static function get_givenAWrite_dataProvider(): array
    {
        return [
            'set'    => [static fn(GuestCachingFeatureDriver $driver) => $driver->set(self::FEATURE, null, true)],
            'setAll' => [static fn(GuestCachingFeatureDriver $driver) => $driver->setAll([
                ['feature' => self::FEATURE, 'scope' => null, 'value' => true],
            ])],
            'setForAllScopes' => [static fn(GuestCachingFeatureDriver $driver) => $driver->setForAllScopes(self::FEATURE, true)],
            'delete'          => [static fn(GuestCachingFeatureDriver $driver) => $driver->delete(self::FEATURE, null)],
            'purge one'       => [static fn(GuestCachingFeatureDriver $driver) => $driver->purge([self::FEATURE])],
            'purge all'       => [static fn(GuestCachingFeatureDriver $driver) => $driver->purge(null)],
        ];
    }

    #[Test]
    public function get_givenAnotherGuestCachingTheOldValueBeforeTheCommit_returnsTheNewValueAfterIt(): void
    {
        // Arrange
        $driver = $this->createDriver(false);
        $driver->set(self::FEATURE, null, false);

        // Act
        DB::transaction(static function () use ($driver): void {
            $driver->set(self::FEATURE, null, true);
            Cache::put(sprintf('guest_feature_value:%s', self::FEATURE), false, 60);
        });

        // Assert
        $this->assertTrue($driver->get(self::FEATURE, null));
    }

    #[Test]
    public function get_givenAReadInATransactionThatIsRolledBack_returnsTheOldValueAfterIt(): void
    {
        // Arrange
        $driver = $this->createDriver(false);
        $driver->set(self::FEATURE, null, false);

        // Act
        DB::beginTransaction();
        $driver->set(self::FEATURE, null, true);
        $valueInTransaction = $driver->get(self::FEATURE, null);
        DB::rollBack();

        // Assert
        $this->assertTrue($valueInTransaction);
        $this->assertFalse($driver->get(self::FEATURE, null));
    }

    /**
     * A driver on a cache that stores; the one the tests are bound to never does.
     */
    private function createDriver(bool $resolvedValue): GuestCachingFeatureDriver
    {
        $driver = new GuestCachingFeatureDriver(
            app('db'),
            app('events'),
            app('config'),
            'database',
            app(CacheService::class),
        );
        $driver->define(self::FEATURE, static fn(): bool => $resolvedValue);
        $driver->define(self::OTHER_FEATURE, static fn(): bool => $resolvedValue);

        return $driver;
    }

    private function createUserWithId(int $id): User
    {
        $user     = new User();
        $user->id = $id;

        return $user;
    }
}
