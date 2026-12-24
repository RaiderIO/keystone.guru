<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Repositories\Swoole\Interfaces\FloorRepositorySwooleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('FloorRepositorySwoole')]
#[Group(Tier::FULL)]
final class FloorRepositorySwooleFilterTest extends PublicTestCase
{
    #[Test]
    public function findByUiMapId_givenUiMapIdOfDungeon_returnsThatDungeonsFloor(): void
    {
        // Arrange
        $floor = $this->getFloorWithUniqueUiMapIdInItsDungeon();

        // Act
        $result = app(FloorRepositorySwooleInterface::class)->findByUiMapId((int)$floor->ui_map_id, $floor->dungeon_id);

        // Assert
        $this->assertSame($floor->id, $result?->id);
    }

    #[Test]
    public function findByUiMapId_givenUiMapIdOfAnotherDungeon_returnsNull(): void
    {
        // Arrange
        $floor        = $this->getFloorWithUniqueUiMapIdInItsDungeon();
        $otherDungeon = Dungeon::query()
            ->whereDoesntHave('floors', static fn($query) => $query->where('ui_map_id', $floor->ui_map_id))
            ->firstOrFail();

        // Act
        $result = app(FloorRepositorySwooleInterface::class)->findByUiMapId((int)$floor->ui_map_id, $otherDungeon->id);

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getDefaultFloorForDungeon_givenDungeonWithDefaultFloor_returnsThatDungeonsDefaultFloor(): void
    {
        // Arrange
        $defaultFloors                  = Floor::query()->where('default', 1)->where('dungeon_id', '!=', 12)->orderBy('dungeon_id')->limit(2)->get();
        [$firstDefault, $secondDefault] = $defaultFloors->all();
        $repository                     = app(FloorRepositorySwooleInterface::class);
        $repository->getDefaultFloorForDungeon($firstDefault->dungeon_id);

        // Act
        $result = $repository->getDefaultFloorForDungeon($secondDefault->dungeon_id);

        // Assert
        $this->assertSame($secondDefault->id, $result?->id);
    }

    #[Test]
    public function getDefaultFloorForDungeon_givenUnknownDungeon_returnsNull(): void
    {
        // Arrange
        $unknownDungeonId = (int)Dungeon::query()->max('id') + 1;

        // Act
        $result = app(FloorRepositorySwooleInterface::class)->getDefaultFloorForDungeon($unknownDungeonId);

        // Assert
        $this->assertNull($result);
    }

    private function getFloorWithUniqueUiMapIdInItsDungeon(): Floor
    {
        return Floor::query()
            ->where('ui_map_id', '>', 0)
            ->whereNotIn('ui_map_id', array_keys(Floor::UI_MAP_ID_MAPPING))
            ->whereNotIn('ui_map_id', Floor::query()->select('ui_map_id')->whereNotNull('ui_map_id')->groupBy('ui_map_id', 'dungeon_id')->havingRaw('COUNT(*) > 1'))
            ->whereNotIn('id', Floor::query()->selectRaw('MIN(id)')->groupBy('dungeon_id'))
            ->orderBy('id')
            ->firstOrFail();
    }
}
