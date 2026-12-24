<?php

namespace Tests\Feature\App\Repository\WalkGraph;

use App\Models\WalkGraph\EnemyPackFloorSwitchWalkDistance;
use App\Models\WalkGraph\EnemyPackWalkDistance;
use App\Models\WalkGraph\FloorSwitchMarkerWalkDistance;
use App\Repositories\Database\WalkGraph\EnemyPackFloorSwitchWalkDistanceRepository;
use App\Repositories\Database\WalkGraph\EnemyPackWalkDistanceRepository;
use App\Repositories\Database\WalkGraph\FloorSwitchMarkerWalkDistanceRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('WalkGraph')]
#[Group(Tier::FULL)]
final class FloorWalkDistanceRepositoryTest extends PublicTestCase
{
    private const int MAPPING_VERSION_ID = 9_990_601;

    private const int OTHER_MAPPING_VERSION_ID = 9_990_602;

    private const int FLOOR_ID = 9_990_611;

    private const int OTHER_FLOOR_ID = 9_990_612;

    /**
     * @param class-string<EnemyPackWalkDistanceRepository|EnemyPackFloorSwitchWalkDistanceRepository|FloorSwitchMarkerWalkDistanceRepository> $repositoryClass
     * @param class-string<Model>                                                                                                              $modelClass
     */
    #[Test]
    #[DataProvider('walkDistanceRepositoryProvider')]
    public function replaceForFloor_givenRowsOfOtherFloorsAndMappingVersions_replacesOnlyThatFloorsRows(
        string $repositoryClass,
        string $modelClass,
        string $idColumn,
        string $otherIdColumn,
    ): void {
        // Arrange
        $modelClass::query()->insert([
            $this->createRow(self::MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn, $otherIdColumn, 1),
            $this->createRow(self::MAPPING_VERSION_ID, self::OTHER_FLOOR_ID, $idColumn, $otherIdColumn, 2),
            $this->createRow(self::OTHER_MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn, $otherIdColumn, 3),
        ]);

        try {
            // Act
            (new $repositoryClass())->replaceForFloor(self::MAPPING_VERSION_ID, self::FLOOR_ID, [
                [$idColumn => 4, $otherIdColumn => 5, 'straight_distance' => 10.0, 'walk_distance' => 12.0],
                [$idColumn => 6, $otherIdColumn => 7, 'straight_distance' => 20.0, 'walk_distance' => null],
            ]);

            // Assert
            $this->assertSame([4, 6], $this->getIds($modelClass, self::MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn));
            $this->assertSame([2], $this->getIds($modelClass, self::MAPPING_VERSION_ID, self::OTHER_FLOOR_ID, $idColumn));
            $this->assertSame([3], $this->getIds($modelClass, self::OTHER_MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn));
        } finally {
            $this->deleteRows($modelClass);
        }
    }

    /**
     * @param class-string<EnemyPackWalkDistanceRepository|EnemyPackFloorSwitchWalkDistanceRepository|FloorSwitchMarkerWalkDistanceRepository> $repositoryClass
     * @param class-string<Model>                                                                                                              $modelClass
     */
    #[Test]
    #[DataProvider('walkDistanceRepositoryProvider')]
    public function getByMappingVersionId_givenRowsOfTwoMappingVersions_returnsOnlyThatVersionsRows(
        string $repositoryClass,
        string $modelClass,
        string $idColumn,
        string $otherIdColumn,
    ): void {
        // Arrange
        $modelClass::query()->insert([
            $this->createRow(self::MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn, $otherIdColumn, 1),
            $this->createRow(self::MAPPING_VERSION_ID, self::OTHER_FLOOR_ID, $idColumn, $otherIdColumn, 2),
            $this->createRow(self::OTHER_MAPPING_VERSION_ID, self::FLOOR_ID, $idColumn, $otherIdColumn, 3),
        ]);

        try {
            // Act
            $rows = (new $repositoryClass())->getByMappingVersionId(self::MAPPING_VERSION_ID);

            // Assert
            $this->assertSame([1, 2], $rows->pluck($idColumn)->sort()->values()->all());
        } finally {
            $this->deleteRows($modelClass);
        }
    }

    /**
     * @return array<string, array{class-string, class-string<Model>, string, string}>
     */
    public static function walkDistanceRepositoryProvider(): array
    {
        return [
            'pack to pack' => [
                EnemyPackWalkDistanceRepository::class,
                EnemyPackWalkDistance::class,
                'enemy_pack_id',
                'other_enemy_pack_id',
            ],
            'pack to floor switch' => [
                EnemyPackFloorSwitchWalkDistanceRepository::class,
                EnemyPackFloorSwitchWalkDistance::class,
                'enemy_pack_id',
                'dungeon_floor_switch_marker_id',
            ],
            'floor switch to floor switch' => [
                FloorSwitchMarkerWalkDistanceRepository::class,
                FloorSwitchMarkerWalkDistance::class,
                'dungeon_floor_switch_marker_id',
                'other_dungeon_floor_switch_marker_id',
            ],
        ];
    }

    /**
     * @return array<string, int|float|Carbon>
     */
    private function createRow(int $mappingVersionId, int $floorId, string $idColumn, string $otherIdColumn, int $id): array
    {
        return [
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            $idColumn            => $id,
            $otherIdColumn       => $id + 100,
            'straight_distance'  => 30.0,
            'walk_distance'      => 40.0,
            'created_at'         => Carbon::now(),
            'updated_at'         => Carbon::now(),
        ];
    }

    /**
     * @param  class-string<Model> $modelClass
     * @return array<mixed>
     */
    private function getIds(string $modelClass, int $mappingVersionId, int $floorId, string $idColumn): array
    {
        return $modelClass::query()
            ->where('mapping_version_id', $mappingVersionId)
            ->where('floor_id', $floorId)
            ->orderBy($idColumn)
            ->pluck($idColumn)
            ->all();
    }

    /**
     * @param class-string<Model> $modelClass
     */
    private function deleteRows(string $modelClass): void
    {
        $modelClass::query()->whereIn('mapping_version_id', [self::MAPPING_VERSION_ID, self::OTHER_MAPPING_VERSION_ID])->delete();
    }
}
