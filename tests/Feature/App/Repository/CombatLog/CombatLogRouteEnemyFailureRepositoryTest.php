<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\CombatLog\CombatLogRouteEnemyFailureRepository;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLogRouteEnemyFailureRepository')]
#[Group(Tier::FULL)]
final class CombatLogRouteEnemyFailureRepositoryTest extends PublicTestCase
{
    /** Ids no seeded row has; the combatlog tables have no foreign keys, so nothing needs to exist behind them */
    private const int DUNGEON_ID               = 9_100_001;
    private const int OTHER_DUNGEON_ID         = 9_100_002;
    private const int MAPPING_VERSION_ID       = 9_200_001;
    private const int OTHER_MAPPING_VERSION_ID = 9_200_002;
    private const int NPC_ID                   = 9_300_001;
    private const int OTHER_NPC_ID             = 9_300_002;
    private const int WORTHLESS_NPC_ID         = 9_300_003;

    private const array NON_ZERO_NPC_IDS = [self::NPC_ID, self::OTHER_NPC_ID];

    private CombatLogRouteEnemyFailureRepository $repository;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository     = new CombatLogRouteEnemyFailureRepository();
        $this->dungeon        = new Dungeon()->forceFill(['id' => self::DUNGEON_ID]);
        $this->mappingVersion = new MappingVersion()->forceFill(['id' => self::MAPPING_VERSION_ID]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogRouteEnemyFailure::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function cursorForHeatmap_givenNonZeroNpcIds_leavesOutOnlyTheNpcsWithoutEnemyForces(): void
    {
        // Arrange
        $withNpc    = $this->createFailure(['npc_id' => self::NPC_ID]);
        $withoutNpc = $this->createFailure(['npc_id' => null]);
        $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->cursorForHeatmap($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS, null);

        // Assert
        $this->assertEqualsCanonicalizing([$withNpc->id, $withoutNpc->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForHeatmap_givenNoNonZeroNpcIds_returnsEveryFailure(): void
    {
        // Arrange
        $failure = $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);

        // Act
        $result = $this->repository->cursorForHeatmap($this->dungeon, $this->mappingVersion, [], []);

        // Assert
        $this->assertSame([$failure->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForHeatmap_givenNpcIds_returnsOnlyTheirFailures(): void
    {
        // Arrange
        $failure = $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => self::OTHER_NPC_ID]);
        $this->createFailure(['npc_id' => null]);

        // Act
        $result = $this->repository->cursorForHeatmap($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS, [self::NPC_ID]);

        // Assert
        $this->assertSame([$failure->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForAnalysis_givenFailures_returnsThoseWithAnNpcInIdOrder(): void
    {
        // Arrange
        $first  = $this->createFailure(['npc_id' => self::OTHER_NPC_ID]);
        $second = $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => null]);
        $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->cursorForAnalysis($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS, null);

        // Assert
        $this->assertSame([$first->id, $second->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForAnalysis_givenNpcIdsAndNoNonZeroNpcIds_returnsOnlyThoseNpcs(): void
    {
        // Arrange
        $failure = $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);
        $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => null]);

        // Act
        $result = $this->repository->cursorForAnalysis($this->dungeon, $this->mappingVersion, [], [self::WORTHLESS_NPC_ID]);

        // Assert
        $this->assertSame([$failure->id], $result->pluck('id')->all());
    }

    #[Test]
    public function cursorForAnalysis_givenNoNpcFilterAtAll_leavesOutTheFailuresWithoutNpc(): void
    {
        // Arrange
        $failure = $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);
        $this->createFailure(['npc_id' => null]);

        // Act
        $result = $this->repository->cursorForAnalysis($this->dungeon, $this->mappingVersion, [], null);

        // Assert
        $this->assertSame([$failure->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getDungeonRouteIds_givenNpcIds_returnsEachRouteOfTheirFailuresOnce(): void
    {
        // Arrange
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 11]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 11]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 12]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => null]);
        $this->createFailure(['npc_id' => self::OTHER_NPC_ID, 'dungeon_route_id' => 13]);
        $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID, 'dungeon_route_id' => 14]);
        $this->createRowsOutsideTheScope();
        $npcIds = [self::NPC_ID, self::WORTHLESS_NPC_ID];

        // Act
        $result  = $this->repository->getDungeonRouteIds($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS, $npcIds, 5);
        $limited = $this->repository->getDungeonRouteIds($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS, $npcIds, 1);

        // Assert
        $this->assertEqualsCanonicalizing([11, 12], $result->all());
        $this->assertCount(1, $limited);
    }

    #[Test]
    public function getCountsPerNpc_givenFailures_returnsTheCountsMostFailuresFirst(): void
    {
        // Arrange
        $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => self::OTHER_NPC_ID]);
        $this->createFailure(['npc_id' => self::OTHER_NPC_ID]);
        $this->createFailure(['npc_id' => self::WORTHLESS_NPC_ID]);
        $this->createFailure(['npc_id' => null]);
        $this->createRowsOutsideTheScope();

        // Act
        $result = $this->repository->getCountsPerNpc($this->dungeon, $this->mappingVersion, self::NON_ZERO_NPC_IDS);

        // Assert
        $this->assertSame([self::OTHER_NPC_ID => 2, self::NPC_ID => 1], $result->all());
    }

    #[Test]
    public function getCountsPerMappingVersionAndNpc_givenDungeon_returnsARowPerPair(): void
    {
        // Arrange
        $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => self::NPC_ID]);
        $this->createFailure(['npc_id' => null]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'mapping_version_id' => self::OTHER_MAPPING_VERSION_ID]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $result = $this->repository->getCountsPerMappingVersionAndNpc($this->dungeon);

        // Assert
        $this->assertEqualsCanonicalizing([
            [self::MAPPING_VERSION_ID, self::NPC_ID, 2],
            [self::MAPPING_VERSION_ID, null, 1],
            [self::OTHER_MAPPING_VERSION_ID, self::NPC_ID, 1],
        ], $this->toRows($result, ['mapping_version_id', 'npc_id', 'failure_count']));
    }

    #[Test]
    public function getCountsPerDungeonRouteAndNpc_givenDungeonRouteIds_returnsARowPerPair(): void
    {
        // Arrange - ids no route of another test has
        $routeId      = 9_400_001;
        $otherRouteId = 9_400_002;
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => $routeId]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => $routeId]);
        $this->createFailure(['npc_id' => null, 'dungeon_route_id' => $routeId]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => $otherRouteId]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 9_400_003]);

        // Act
        $result = $this->repository->getCountsPerDungeonRouteAndNpc([$routeId, $otherRouteId]);

        // Assert
        $this->assertEqualsCanonicalizing([
            [$routeId, self::NPC_ID, 2],
            [$routeId, null, 1],
            [$otherRouteId, self::NPC_ID, 1],
        ], $this->toRows($result, ['dungeon_route_id', 'npc_id', 'failure_count']));
    }

    #[Test]
    public function deleteByDungeonId_givenDungeonId_deletesOnlyItsFailures(): void
    {
        // Arrange
        $this->createFailure();
        $this->createFailure();
        $other = $this->createFailure(['dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $deleted = $this->repository->deleteByDungeonId(self::DUNGEON_ID);

        // Assert
        $this->assertSame(2, $deleted);
        $this->assertSame([$other->id], $this->getRemainingIds());
    }

    #[Test]
    public function deleteByDungeonIds_givenDungeonIds_deletesOnlyTheirFailures(): void
    {
        // Arrange
        $this->createFailure();
        $other = $this->createFailure(['dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $deleted = $this->repository->deleteByDungeonIds(collect([self::DUNGEON_ID]));

        // Assert
        $this->assertSame(1, $deleted);
        $this->assertSame([$other->id], $this->getRemainingIds());
    }

    #[Test]
    public function deleteByDungeonIds_givenNull_deletesTheFailuresOfEveryDungeon(): void
    {
        // Arrange
        $this->createFailure();
        $this->createFailure(['dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $this->repository->deleteByDungeonIds(null);

        // Assert
        $this->assertSame([], $this->getRemainingIds());
    }

    /**
     * A failure of another dungeon and one of another mapping version, for the npc and a route the tests ask for.
     */
    private function createRowsOutsideTheScope(): void
    {
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 21, 'dungeon_id' => self::OTHER_DUNGEON_ID]);
        $this->createFailure(['npc_id' => self::NPC_ID, 'dungeon_route_id' => 22, 'mapping_version_id' => self::OTHER_MAPPING_VERSION_ID]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createFailure(array $attributes = []): CombatLogRouteEnemyFailure
    {
        return CombatLogRouteEnemyFailure::factory()->create(array_merge([
            'dungeon_id'         => self::DUNGEON_ID,
            'mapping_version_id' => self::MAPPING_VERSION_ID,
        ], $attributes));
    }

    /**
     * @param  Collection<int, CombatLogRouteEnemyFailure> $failures
     * @param  array<int, string>                          $columns
     * @return array<int, array<int, int|null>>
     */
    private function toRows(Collection $failures, array $columns): array
    {
        return $failures
            ->map(static fn(CombatLogRouteEnemyFailure $failure): array => array_map(
                static fn(string $column): ?int => $failure->getAttribute($column) === null ? null : (int)$failure->getAttribute($column),
                $columns,
            ))
            ->values()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function getRemainingIds(): array
    {
        return CombatLogRouteEnemyFailure::query()
            ->whereIn('dungeon_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])
            ->pluck('id')
            ->all();
    }
}
