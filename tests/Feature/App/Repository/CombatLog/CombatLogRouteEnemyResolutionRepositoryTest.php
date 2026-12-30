<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\CombatLog\CombatLogRouteEnemyResolutionRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLogRouteEnemyResolutionRepository')]
#[Group(Tier::FULL)]
final class CombatLogRouteEnemyResolutionRepositoryTest extends PublicTestCase
{
    /** Ids no seeded row has; the combatlog tables have no foreign keys, so nothing needs to exist behind them */
    private const int DUNGEON_ID               = 9_100_001;
    private const int OTHER_DUNGEON_ID         = 9_100_002;
    private const int MAPPING_VERSION_ID       = 9_200_001;
    private const int OTHER_MAPPING_VERSION_ID = 9_200_002;
    private const int NPC_ID                   = 9_300_001;
    private const int OTHER_NPC_ID             = 9_300_002;
    private const int ROUTE_ID                 = 9_400_001;
    private const int OTHER_ROUTE_ID           = 9_400_002;
    private const int THIRD_ROUTE_ID           = 9_400_003;

    private CombatLogRouteEnemyResolutionRepository $repository;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository     = new CombatLogRouteEnemyResolutionRepository();
        $this->dungeon        = new Dungeon()->forceFill(['id' => self::DUNGEON_ID]);
        $this->mappingVersion = new MappingVersion()->forceFill(['id' => self::MAPPING_VERSION_ID]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogRouteEnemyResolution::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function cursorForHeatmap_givenNoFilters_returnsEveryResolutionOfTheMappingVersion(): void
    {
        // Arrange
        $near = $this->createResolution(['weighted_distance' => 10]);
        $far  = $this->createResolution(['weighted_distance' => 50, 'npc_id' => null]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->cursorForHeatmap($this->dungeon, $this->mappingVersion, null, null);

        // Assert
        $this->assertEqualsCanonicalizing([$near->id, $far->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForHeatmap_givenNpcIdsAndMinDistance_returnsOnlyMatchingResolutions(): void
    {
        // Arrange
        $atTheMinimum = $this->createResolution(['weighted_distance' => 30]);
        $this->createResolution(['weighted_distance' => 29]);
        $this->createResolution(['weighted_distance' => 40, 'npc_id' => self::OTHER_NPC_ID]);

        // Act
        $result = $this->repository->cursorForHeatmap($this->dungeon, $this->mappingVersion, [self::NPC_ID], 30.0);

        // Assert
        $this->assertSame([$atTheMinimum->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getForAnalysis_givenFilters_returnsMatchingResolutionsInIdOrder(): void
    {
        // Arrange
        $first  = $this->createResolution(['weighted_distance' => 50]);
        $second = $this->createResolution(['weighted_distance' => 40]);
        $this->createResolution(['weighted_distance' => 29]);
        $this->createResolution(['weighted_distance' => 40, 'npc_id' => self::OTHER_NPC_ID]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->getForAnalysis($this->dungeon, $this->mappingVersion, [self::NPC_ID], 30.0);

        // Assert
        $this->assertSame([$first->id, $second->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getFurthest_givenLimit_returnsTheFurthestFirst(): void
    {
        // Arrange
        $second = $this->createResolution(['weighted_distance' => 40]);
        $first  = $this->createResolution(['weighted_distance' => 50]);
        $this->createResolution(['weighted_distance' => 35]);
        $this->createResolution(['weighted_distance' => 60, 'npc_id' => self::OTHER_NPC_ID]);
        $this->createRowsOutsideTheScope();

        // Act
        $result       = $this->repository->getFurthest($this->dungeon, $this->mappingVersion, [self::NPC_ID], null, 2);
        $fromDistance = $this->repository->getFurthest($this->dungeon, $this->mappingVersion, [self::NPC_ID], 45.0, 2);

        // Assert
        $this->assertSame([$first->id, $second->id], $result->pluck('id')->all());
        $this->assertSame([$first->id], $fromDistance->pluck('id')->all());
    }

    #[Test]
    public function getFurthestDungeonRouteIds_givenLimit_returnsEachLocalRouteOnceFurthestFirst(): void
    {
        // Arrange - the first route is the furthest off, but only in its second resolution
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID, 'weighted_distance' => 30]);
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID, 'weighted_distance' => 60]);
        $this->createResolution(['dungeon_route_id' => self::OTHER_ROUTE_ID, 'weighted_distance' => 50]);
        $this->createResolution(['dungeon_route_id' => self::THIRD_ROUTE_ID, 'weighted_distance' => 40]);
        $this->createResolution(['dungeon_route_id' => null, 'weighted_distance' => 90]);
        $this->createResolution(['dungeon_route_id' => 9_400_004, 'weighted_distance' => 90, 'source' => 'staging']);
        $this->createResolution(['dungeon_route_id' => 9_400_005, 'weighted_distance' => 90, 'npc_id' => self::OTHER_NPC_ID]);
        $this->createRowsOutsideTheScope();

        // Act
        $result       = $this->repository->getFurthestDungeonRouteIds($this->dungeon, $this->mappingVersion, [self::NPC_ID], null, 2);
        $fromDistance = $this->repository->getFurthestDungeonRouteIds($this->dungeon, $this->mappingVersion, [self::NPC_ID], 55.0, 2);

        // Assert
        $this->assertSame([self::ROUTE_ID, self::OTHER_ROUTE_ID], $result->all());
        $this->assertSame([self::ROUTE_ID], $fromDistance->all());
    }

    #[Test]
    public function getCountsPerNpc_givenResolutions_returnsTheCountsMostResolutionsFirst(): void
    {
        // Arrange
        $this->createResolution();
        $this->createResolution(['npc_id' => self::OTHER_NPC_ID]);
        $this->createResolution(['npc_id' => self::OTHER_NPC_ID]);
        $this->createResolution(['npc_id' => null]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->getCountsPerNpc($this->dungeon, $this->mappingVersion);

        // Assert
        $this->assertSame([self::OTHER_NPC_ID => 2, self::NPC_ID => 1], $result->all());
    }

    #[Test]
    public function getCountsPerMappingVersion_givenDungeon_returnsTheCountOfEach(): void
    {
        // Arrange
        $this->createResolution();
        $this->createResolution();
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->getCountsPerMappingVersion($this->dungeon);

        // Assert
        $this->assertEqualsCanonicalizing(
            [self::MAPPING_VERSION_ID => 2, self::OTHER_MAPPING_VERSION_ID => 1],
            $result->all(),
        );
        $this->assertSame(2, $result->get(self::MAPPING_VERSION_ID));
    }

    #[Test]
    public function getCountsPerDungeonRoute_givenDungeonRouteIds_countsOnlyTheirLocalResolutions(): void
    {
        // Arrange
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID]);
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID]);
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID, 'source' => 'staging']);
        $this->createResolution(['dungeon_route_id' => self::OTHER_ROUTE_ID]);
        $this->createResolution(['dungeon_route_id' => self::THIRD_ROUTE_ID]);

        // Act
        $result = $this->repository->getCountsPerDungeonRoute([self::ROUTE_ID, self::OTHER_ROUTE_ID]);

        // Assert
        $this->assertCount(2, $result);
        $this->assertSame(2, $result->get(self::ROUTE_ID));
        $this->assertSame(1, $result->get(self::OTHER_ROUTE_ID));
    }

    #[Test]
    public function countDungeonRoutes_givenTheSameRouteIdFromTwoSources_countsTwoRoutes(): void
    {
        // Arrange
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID]);
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID]);
        $this->createResolution(['dungeon_route_id' => self::ROUTE_ID, 'source' => 'staging']);
        $this->createResolution(['dungeon_route_id' => null]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->countDungeonRoutes($this->dungeon, $this->mappingVersion);

        // Assert
        $this->assertSame(2, $result);
    }

    #[Test]
    public function deleteByDungeonId_givenDungeonId_deletesOnlyItsResolutions(): void
    {
        // Arrange
        $this->createResolution();
        $this->createResolution();
        $other = $this->createResolution(['dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $deleted = $this->repository->deleteByDungeonId(self::DUNGEON_ID);

        // Assert
        $this->assertSame(2, $deleted);
        $this->assertSame(
            [$other->id],
            CombatLogRouteEnemyResolution::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])->pluck('id')->all(),
        );
    }

    /**
     * A resolution of another dungeon and one of another mapping version, both further off than any the tests ask for.
     */
    private function createRowsOutsideTheScope(): void
    {
        $this->createResolution(['dungeon_id' => self::OTHER_DUNGEON_ID, 'dungeon_route_id' => 9_400_021, 'weighted_distance' => 99]);
        $this->createResolution(['mapping_version_id' => self::OTHER_MAPPING_VERSION_ID, 'dungeon_route_id' => 9_400_022, 'weighted_distance' => 99]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createResolution(array $attributes = []): CombatLogRouteEnemyResolution
    {
        return CombatLogRouteEnemyResolution::factory()->create(array_merge([
            'dungeon_id'         => self::DUNGEON_ID,
            'mapping_version_id' => self::MAPPING_VERSION_ID,
            'npc_id'             => self::NPC_ID,
        ], $attributes));
    }
}
