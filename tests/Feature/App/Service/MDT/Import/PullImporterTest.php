<?php

namespace Tests\Feature\App\Service\MDT\Import;

use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\Import\PullImporter;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\Models\ImportStringPulls;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The MDT side of a pull is the dungeon's MDT clone list, which the importer reads through the cache service; the
 * tests stub that cache so each one controls exactly which MDT clones and which Keystone.guru enemies exist.
 */
#[Group('MDT')]
#[Group('PullImporter')]
#[Group(Tier::FULL)]
final class PullImporterTest extends PublicTestCase
{
    private const int MDT_NPC_INDEX   = 3;
    private const int NPC_ID          = 900001;
    private const int OTHER_NPC_ID    = 900002;
    private const int OTHER_NPC_INDEX = 4;

    #[Test]
    public function parseValuePulls_givenAKnownCloneIndex_returnsThePullWithTheEnemy(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [1]]],
        );

        // Act
        $result = $this->createPullImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1)])
            ->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAnUnknownCloneIndex_returnsACloneIndexWarningAndSkipsThePull(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [2]]],
        );

        // Act
        $result = $this->createPullImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1)])
            ->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([
            [
                sprintf(__('services.mdt.io.import_string.category.pull'), 1),
                sprintf(__('services.mdt.io.import_string.unable_to_find_mdt_enemy_for_clone_index'), 2, self::MDT_NPC_INDEX),
            ],
            [
                sprintf(__('services.mdt.io.import_string.category.pull'), 1),
                __('services.mdt.io.import_string.unable_to_find_enemies_pull_skipped'),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertSame([], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAnUnknownCloneIndexNextToAKnownOne_returnsACloneIndexWarningAndKeepsThePull(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [1, 2]]],
        );

        // Act
        $result = $this->createPullImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1)])
            ->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([
            sprintf(__('services.mdt.io.import_string.unable_to_find_mdt_enemy_for_clone_index'), 2, self::MDT_NPC_INDEX),
        ], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAnMdtEnemyWithoutKgEquivalent_returnsAKgEquivalentWarning(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [1], self::OTHER_NPC_INDEX => [1]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::OTHER_NPC_INDEX, self::OTHER_NPC_ID, 1),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([
            [
                sprintf(__('services.mdt.io.import_string.category.pull'), 1),
                sprintf(__('services.mdt.io.import_string.unable_to_find_kg_equivalent_for_mdt_enemy'), 1, 'Other npc', self::OTHER_NPC_ID),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenATeemingMdtEnemyWithoutKgEquivalent_returnsNoKgEquivalentWarning(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [1], self::OTHER_NPC_INDEX => [1]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::OTHER_NPC_INDEX, self::OTHER_NPC_ID, 1, teeming: MapObjectTeeming::Visible),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAShroudedMdtEnemyWithoutKgEquivalent_returnsNoKgEquivalentWarning(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1)],
            [[self::MDT_NPC_INDEX => [1], self::OTHER_NPC_INDEX => [1]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::OTHER_NPC_INDEX, self::OTHER_NPC_ID, 1, seasonalType: EnemySeasonalType::Shrouded),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenATeemingKgEnemyOnANonTeemingRoute_returnsThePullWithoutTheTeemingEnemy(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [
                $this->createKgEnemy(10, self::NPC_ID, 1),
                $this->createKgEnemy(11, self::NPC_ID, 2, teeming: MapObjectTeeming::Visible),
            ],
            [[self::MDT_NPC_INDEX => [1, 2]]],
            isRouteTeeming: false,
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenATeemingKgEnemyOnATeemingRoute_returnsThePullWithTheTeemingEnemy(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [
                $this->createKgEnemy(10, self::NPC_ID, 1),
                $this->createKgEnemy(11, self::NPC_ID, 2, teeming: MapObjectTeeming::Visible),
            ],
            [[self::MDT_NPC_INDEX => [1, 2]]],
            isRouteTeeming: true,
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10, 11]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAnMdtPlaceholderKgEnemy_returnsThePullWithoutThePlaceholder(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [
                $this->createKgEnemy(10, self::NPC_ID, 1),
                $this->createKgEnemy(11, self::NPC_ID, 2, seasonalType: EnemySeasonalType::MdtPlaceholder),
            ],
            [[self::MDT_NPC_INDEX => [1, 2]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAKgEnemyOfAnotherSeasonalIndex_returnsAnEmptyPullWithoutWarning(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1, seasonalIndex: 1)],
            [[self::MDT_NPC_INDEX => [1]]],
            seasonalIndex: 0,
        );

        // Act
        $result = $this->createPullImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1)])
            ->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenAKgEnemyOfTheSameSeasonalIndex_returnsThePullWithTheEnemy(): void
    {
        // Arrange
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1, seasonalIndex: 1)],
            [[self::MDT_NPC_INDEX => [1]]],
            seasonalIndex: 1,
        );

        // Act
        $result = $this->createPullImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1)])
            ->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([], $this->warningMessages($result));
        $this->assertSame([[10]], $this->killZoneEnemyIds($result));
    }

    #[Test]
    public function parseValuePulls_givenMorePullsThanTheLimit_returnsALimitError(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.kill_zones' => 1]);
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1), $this->createKgEnemy(11, self::NPC_ID, 2)],
            [[self::MDT_NPC_INDEX => [1]], [self::MDT_NPC_INDEX => [2]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertSame([
            [
                __('services.mdt.io.import_string.category.pulls'),
                __('services.mdt.io.import_string.limit_reached_pulls', ['limit' => 1]),
            ],
        ], $result->getErrors()->map(static fn(ImportError $error) => [$error->getCategory(), $error->getMessage()])->all());
    }

    #[Test]
    public function parseValuePulls_givenAsManyPullsAsTheLimit_returnsNoLimitError(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.kill_zones' => 2]);
        $importStringPulls = $this->createImportStringPulls(
            [$this->createKgEnemy(10, self::NPC_ID, 1), $this->createKgEnemy(11, self::NPC_ID, 2)],
            [[self::MDT_NPC_INDEX => [1]], [self::MDT_NPC_INDEX => [2]]],
        );

        // Act
        $result = $this->createPullImporter([
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 1),
            $this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2),
        ])->parseValuePulls($importStringPulls);

        // Assert
        $this->assertCount(0, $result->getErrors());
        $this->assertSame([[10], [11]], $this->killZoneEnemyIds($result));
    }

    /**
     * @param list<Enemy>             $kgEnemies
     * @param list<array<int, mixed>> $mdtPulls
     */
    private function createImportStringPulls(
        array $kgEnemies,
        array $mdtPulls,
        bool  $isRouteTeeming = false,
        ?int  $seasonalIndex = null,
    ): ImportStringPulls {
        $dungeon = Dungeon::query()->where('key', DungeonKey::ARA_KARA_CITY_OF_ECHOES->value)->firstOrFail();

        $mappingVersion     = new MappingVersion();
        $mappingVersion->id = 0;
        $mappingVersion->setRelation('enemies', new EloquentCollection($kgEnemies));

        return new ImportStringPulls(
            new Collection(),
            new Collection(),
            $dungeon,
            $mappingVersion,
            $isRouteTeeming,
            $seasonalIndex,
            $mdtPulls,
        );
    }

    /**
     * @param list<Enemy> $mdtEnemies
     */
    private function createPullImporter(array $mdtEnemies): PullImporter
    {
        $cacheService = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('remember')->willReturn(collect($mdtEnemies));

        return new PullImporter(
            $cacheService,
            app(CoordinatesServiceInterface::class),
            app(DungeonRouteRepositoryInterface::class),
            app(KillZoneRepositoryInterface::class),
            app(KillZoneEnemyRepositoryInterface::class),
            app(KillZoneSpellRepositoryInterface::class),
            app(NpcEnemyForcesRepositoryInterface::class),
            app(MDTImportStringServiceLoggingInterface::class),
        );
    }

    private function createMdtEnemy(
        int                $mdtNpcIndex,
        int                $npcId,
        int                $cloneIndex,
        ?MapObjectTeeming  $teeming = null,
        ?EnemySeasonalType $seasonalType = null,
    ): Enemy {
        $enemy = new Enemy([
            'npc_id'        => $npcId,
            'mdt_id'        => $cloneIndex,
            'teeming'       => $teeming,
            'seasonal_type' => $seasonalType,
        ]);
        $enemy->mdt_npc_index = $mdtNpcIndex;
        $enemy->setRelation('npc', new Npc([
            'id'   => $npcId,
            'name' => $npcId === self::NPC_ID ? 'Npc' : 'Other npc',
        ]));

        return $enemy;
    }

    private function createKgEnemy(
        int                $id,
        int                $npcId,
        int                $mdtId,
        ?MapObjectTeeming  $teeming = null,
        ?EnemySeasonalType $seasonalType = null,
        ?int               $seasonalIndex = null,
    ): Enemy {
        $enemy = new Enemy([
            'npc_id'         => $npcId,
            'mdt_id'         => $mdtId,
            'teeming'        => $teeming,
            'seasonal_type'  => $seasonalType,
            'seasonal_index' => $seasonalIndex,
        ]);
        $enemy->id = $id;
        $enemy->setRelation('npc', null);

        return $enemy;
    }

    /**
     * @return array<int, string>
     */
    private function warningMessages(ImportStringPulls $importStringPulls): array
    {
        return $importStringPulls->getWarnings()->map(static fn(ImportWarning $warning) => $warning->getMessage())->values()->all();
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function warningCategoriesAndMessages(ImportStringPulls $importStringPulls): array
    {
        return $importStringPulls->getWarnings()
            ->map(static fn(ImportWarning $warning) => [$warning->getCategory(), $warning->getMessage()])
            ->values()
            ->all();
    }

    /**
     * @return array<int, list<int>>
     */
    private function killZoneEnemyIds(ImportStringPulls $importStringPulls): array
    {
        return $importStringPulls->getKillZoneAttributes()
            ->map(static fn(array $attributes) => array_column($attributes['killZoneEnemies'], 'enemy_id'))
            ->values()
            ->all();
    }
}
