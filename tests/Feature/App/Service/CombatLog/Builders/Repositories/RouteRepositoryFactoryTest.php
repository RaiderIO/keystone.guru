<?php

namespace Tests\Feature\App\Service\CombatLog\Builders\Repositories;

use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\KillZone\KillZoneSpell;
use App\Models\Season;
use App\Repositories\Swoole\Interfaces\DungeonRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\EnemyRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\FloorRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\NpcRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\Builders\CombatLogRouteDungeonRouteBuilder;
use App\Service\CombatLog\Builders\Repositories\RouteReadCatalog;
use App\Service\CombatLog\Builders\Repositories\RouteRepositoryFactory;
use App\Service\CombatLog\Builders\Repositories\RouteWriterSet;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Swoole\Http\Server;
use Tests\Feature\Traits\LoadsJsonFiles;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('CombatLogRoute')]
#[Group('DungeonRouteBuilder')]
final class RouteRepositoryFactoryTest extends PublicTestCase
{
    use LoadsJsonFiles;

    private const string FIXTURE_NAME = 'TWW/tww_s1_ara_kara_city_of_echoes_3';

    private const string FIXTURE_ROOT_PATH = '../../../../../Controller/Api/V1/APICombatLogController/';

    private const array ROUTE_MODELS = [
        DungeonRoute::class,
        DungeonRouteAffixGroup::class,
        KillZone::class,
        KillZoneEnemy::class,
        KillZoneSpell::class,
    ];

    #[Test]
    #[Group(Tier::FULL)]
    public function stubWriters_givenRouteBuiltWithThem_writesNoRows(): void
    {
        // Arrange
        $writers = app(RouteRepositoryFactory::class)->stubWriters();

        // Act
        $writtenRows = $this->buildRouteAndCountWrittenRows($writers);

        // Assert
        $this->assertSame(array_fill_keys(self::ROUTE_MODELS, 0), $writtenRows);
    }

    /**
     * The control for the test above: the same route does write to every one of the tables when it is saved.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function databaseWriters_givenRouteBuiltWithThem_writesRowsInEveryTable(): void
    {
        // Arrange
        $writers = app(RouteRepositoryFactory::class)->databaseWriters();

        // Act
        $writtenRows = $this->buildRouteAndCountWrittenRows($writers);

        // Assert
        $this->assertSame(1, $writtenRows[DungeonRoute::class]);
        $this->assertSame(1, $writtenRows[DungeonRouteAffixGroup::class]);
        $this->assertGreaterThan(0, $writtenRows[KillZone::class]);
        $this->assertGreaterThan(0, $writtenRows[KillZoneEnemy::class]);
        $this->assertGreaterThan(0, $writtenRows[KillZoneSpell::class]);
    }

    #[Test]
    public function stubWriters_givenTwoCalls_returnsFreshStubs(): void
    {
        // Arrange
        $factory = $this->createFactory();

        // Act
        $first  = $factory->stubWriters();
        $second = $factory->stubWriters();

        // Assert
        $this->assertNotSame($first->killZoneRepository, $second->killZoneRepository);
    }

    #[Test]
    public function memoizingReadCatalog_givenSwooleServer_returnsTheRepositoriesOfTheWorker(): void
    {
        // Arrange
        if (!extension_loaded('swoole') && !extension_loaded('openswoole')) {
            $this->markTestSkipped('The swoole extension is not loaded');
        }

        app()->instance(Server::class, new \stdClass());
        $enemyRepository   = $this->createStub(EnemyRepositorySwooleInterface::class);
        $npcRepository     = $this->createStub(NpcRepositorySwooleInterface::class);
        $spellRepository   = $this->createStub(SpellRepositorySwooleInterface::class);
        $floorRepository   = $this->createStub(FloorRepositorySwooleInterface::class);
        $dungeonRepository = $this->createStub(DungeonRepositorySwooleInterface::class);
        $factory           = $this->createFactory($enemyRepository, $npcRepository, $spellRepository, $floorRepository, $dungeonRepository);

        // Act
        $readCatalog = $factory->memoizingReadCatalog();

        // Assert
        $this->assertSame($enemyRepository, $readCatalog->enemyRepository);
        $this->assertSame($npcRepository, $readCatalog->npcRepository);
        $this->assertSame($spellRepository, $readCatalog->spellRepository);
        $this->assertSame($floorRepository, $readCatalog->floorRepository);
        $this->assertSame($dungeonRepository, $readCatalog->dungeonRepository);
    }

    #[Test]
    public function memoizingReadCatalog_givenNoSwooleServer_returnsTheDatabaseCatalog(): void
    {
        // Arrange
        $factory = $this->createFactory();

        // Act
        $readCatalog = $factory->memoizingReadCatalog();

        // Assert
        $this->assertSame($factory->databaseReadCatalog(), $readCatalog);
        $this->assertNotInstanceOf(EnemyRepositorySwooleInterface::class, $readCatalog->enemyRepository);
    }

    private function createFactory(
        ?EnemyRepositorySwooleInterface   $enemyRepository = null,
        ?NpcRepositorySwooleInterface     $npcRepository = null,
        ?SpellRepositorySwooleInterface   $spellRepository = null,
        ?FloorRepositorySwooleInterface   $floorRepository = null,
        ?DungeonRepositorySwooleInterface $dungeonRepository = null,
    ): RouteRepositoryFactory {
        return new RouteRepositoryFactory(
            app(RouteWriterSet::class),
            app(RouteReadCatalog::class),
            $enemyRepository ?? $this->createStub(EnemyRepositorySwooleInterface::class),
            $npcRepository ?? $this->createStub(NpcRepositorySwooleInterface::class),
            $spellRepository ?? $this->createStub(SpellRepositorySwooleInterface::class),
            $floorRepository ?? $this->createStub(FloorRepositorySwooleInterface::class),
            $dungeonRepository ?? $this->createStub(DungeonRepositorySwooleInterface::class),
        );
    }

    /**
     * @return array<class-string, int> Rows added per model of the route
     */
    private function buildRouteAndCountWrittenRows(RouteWriterSet $writers): array
    {
        // A season and an affix group of our own choosing: the dungeon of the fixture has none once its season is over,
        // and then no build would write the affix group.
        $seasonService = $this->createStub(SeasonServiceInterface::class);
        $seasonService->method('getActiveSeasonForDungeon')->willReturn(Season::query()->firstOrFail());
        $seasonAffixGroupService = $this->createStub(SeasonAffixGroupServiceInterface::class);
        $seasonAffixGroupService->method('getAffixGroupAt')->willReturn(AffixGroup::query()->firstOrFail());

        $combatLogRoute = CombatLogRouteRequestDto::createFromArray(
            $this->getJsonData(self::FIXTURE_NAME, self::FIXTURE_ROOT_PATH),
        );
        $countsBefore = $this->countRows();
        $dungeonRoute = null;

        try {
            $builder = new CombatLogRouteDungeonRouteBuilder(
                $seasonService,
                $seasonAffixGroupService,
                app(CoordinatesServiceInterface::class),
                $writers,
                app(RouteRepositoryFactory::class)->databaseReadCatalog(),
                $combatLogRoute,
                -1,
            );
            $dungeonRoute = $builder->getDungeonRoute();

            $killZones = $builder->build()->killZones;
            $this->assertNotEmpty($killZones, 'The build must have made pulls, or there was nothing to write');

            $countsAfter = $this->countRows();
        } finally {
            $dungeonRoute?->delete();
        }

        $writtenRows = [];
        foreach (self::ROUTE_MODELS as $modelClass) {
            $writtenRows[$modelClass] = $countsAfter[$modelClass] - $countsBefore[$modelClass];
        }

        return $writtenRows;
    }

    /**
     * @return array<class-string, int>
     */
    private function countRows(): array
    {
        $result = [];
        foreach (self::ROUTE_MODELS as $modelClass) {
            $result[$modelClass] = $modelClass::query()->count();
        }

        return $result;
    }
}
