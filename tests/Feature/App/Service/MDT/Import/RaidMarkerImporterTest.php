<?php

namespace Tests\Feature\App\Service\MDT\Import;

use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteEnemyRaidMarkerRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\Import\RaidMarkerImporter;
use App\Service\MDT\Models\ImportStringRaidMarkers;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The MDT side of a raid marker is the dungeon's MDT clone list, which the importer reads through the cache service;
 * the tests stub that cache so each one controls exactly which MDT clones and which Keystone.guru enemies exist.
 */
#[Group('MDT')]
#[Group('RaidMarkerImporter')]
#[Group(Tier::FULL)]
final class RaidMarkerImporterTest extends PublicTestCase
{
    private const int MDT_NPC_INDEX    = 3;
    private const int NPC_ID           = 900001;
    private const int RAID_MARKER_STAR = 1;

    #[Test]
    public function parseEnemyAssignments_givenAKnownCloneIndex_returnsTheRaidMarker(): void
    {
        // Arrange
        $importStringRaidMarkers = $this->createImportStringRaidMarkers(
            [$this->createKgEnemy(10, self::NPC_ID, 2)],
            [self::MDT_NPC_INDEX => [2 => self::RAID_MARKER_STAR]],
        );

        // Act
        $result = $this->createRaidMarkerImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2)])
            ->parseEnemyAssignments($importStringRaidMarkers);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([
            ['npc_id' => self::NPC_ID, 'mdt_id' => 2, 'enemy_id' => 10, 'raid_marker_id' => self::RAID_MARKER_STAR],
        ], $result->getRaidMarkerAttributes()->all());
    }

    #[Test]
    public function parseEnemyAssignments_givenAnUnknownCloneIndex_returnsACloneIndexWarningWithoutRaidMarker(): void
    {
        // Arrange
        $importStringRaidMarkers = $this->createImportStringRaidMarkers(
            [$this->createKgEnemy(10, self::NPC_ID, 2)],
            [self::MDT_NPC_INDEX => [5 => self::RAID_MARKER_STAR]],
        );

        // Act
        $result = $this->createRaidMarkerImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2)])
            ->parseEnemyAssignments($importStringRaidMarkers);

        // Assert
        $this->assertSame([
            [
                __('services.mdt.io.import_string.category.raid_markers'),
                sprintf(__('services.mdt.io.import_string.unable_to_find_mdt_enemy_for_clone_index'), 5, self::MDT_NPC_INDEX),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertCount(0, $result->getRaidMarkerAttributes());
    }

    #[Test]
    public function parseEnemyAssignments_givenAnMdtEnemyWithoutKgEquivalent_returnsAKgEquivalentWarningWithoutRaidMarker(): void
    {
        // Arrange
        $importStringRaidMarkers = $this->createImportStringRaidMarkers(
            [$this->createKgEnemy(10, self::NPC_ID, 7)],
            [self::MDT_NPC_INDEX => [2 => self::RAID_MARKER_STAR]],
        );

        // Act
        $result = $this->createRaidMarkerImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2)])
            ->parseEnemyAssignments($importStringRaidMarkers);

        // Assert
        $this->assertSame([
            [
                __('services.mdt.io.import_string.category.raid_markers'),
                sprintf(__('services.mdt.io.import_string.unable_to_find_kg_equivalent_for_mdt_enemy'), 2, 'Npc', self::NPC_ID),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertCount(0, $result->getRaidMarkerAttributes());
    }

    #[Test]
    public function parseEnemyAssignments_givenAnUnknownRaidMarkerId_returnsNoRaidMarkerAndNoWarning(): void
    {
        // Arrange
        $importStringRaidMarkers = $this->createImportStringRaidMarkers(
            [$this->createKgEnemy(10, self::NPC_ID, 2)],
            [self::MDT_NPC_INDEX => [2 => 9]],
        );

        // Act
        $result = $this->createRaidMarkerImporter([$this->createMdtEnemy(self::MDT_NPC_INDEX, self::NPC_ID, 2)])
            ->parseEnemyAssignments($importStringRaidMarkers);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertCount(0, $result->getRaidMarkerAttributes());
    }

    /**
     * @param list<Enemy>       $kgEnemies
     * @param array<int, mixed> $mdtEnemyAssignments
     */
    private function createImportStringRaidMarkers(array $kgEnemies, array $mdtEnemyAssignments): ImportStringRaidMarkers
    {
        $dungeon = Dungeon::query()->where('key', DungeonKey::ARA_KARA_CITY_OF_ECHOES->value)->firstOrFail();

        $mappingVersion     = new MappingVersion();
        $mappingVersion->id = 0;
        $mappingVersion->setRelation('enemies', new EloquentCollection($kgEnemies));

        return new ImportStringRaidMarkers(new Collection(), $dungeon, $mappingVersion, $mdtEnemyAssignments);
    }

    /**
     * @param list<Enemy> $mdtEnemies
     */
    private function createRaidMarkerImporter(array $mdtEnemies): RaidMarkerImporter
    {
        $cacheService = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('remember')->willReturn(collect($mdtEnemies));

        return new RaidMarkerImporter(
            $cacheService,
            app(CoordinatesServiceInterface::class),
            app(DungeonRouteEnemyRaidMarkerRepositoryInterface::class),
        );
    }

    private function createMdtEnemy(int $mdtNpcIndex, int $npcId, int $cloneIndex): Enemy
    {
        $enemy = new Enemy([
            'npc_id' => $npcId,
            'mdt_id' => $cloneIndex,
        ]);
        $enemy->mdt_npc_index = $mdtNpcIndex;
        $enemy->setRelation('npc', new Npc(['id' => $npcId, 'name' => 'Npc']));

        return $enemy;
    }

    private function createKgEnemy(int $id, int $npcId, int $mdtId): Enemy
    {
        $enemy = new Enemy([
            'npc_id' => $npcId,
            'mdt_id' => $mdtId,
        ]);
        $enemy->id = $id;

        return $enemy;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function warningCategoriesAndMessages(ImportStringRaidMarkers $importStringRaidMarkers): array
    {
        return $importStringRaidMarkers->getWarnings()
            ->map(static fn(ImportWarning $warning) => [$warning->getCategory(), $warning->getMessage()])
            ->values()
            ->all();
    }
}
