<?php

namespace Tests\Feature\Console\Commands\Mapping;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Floor\Floor;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Mapping')]
#[Group(Tier::FULL)]
final class RotateIngameCoordsTest extends TestCase
{
    private const string DUNGEON_KEY       = 'rotate_ingame_coords_test';
    private const string OTHER_DUNGEON_KEY = 'rotate_ingame_coords_other_test';

    #[Test]
    public function handle_givenDungeonWithFloors_returnsRegularFloorsRotatedAndFacadeAndOtherDungeonsUntouched(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon(self::DUNGEON_KEY);
        $otherDungeon = $this->createDungeon(self::OTHER_DUNGEON_KEY);

        try {
            $floor       = $this->createFloor($dungeon, false, 100, 200, 300, 400);
            $facadeFloor = $this->createFloor($dungeon, true, 100, 200, 300, 400);
            $otherFloor  = $this->createFloor($otherDungeon, false, 100, 200, 300, 400);

            // Act
            $this->artisan('mapping:rotateingamecoords', ['dungeon' => self::DUNGEON_KEY])
                ->expectsOutputToContain(sprintf('- Rotated floor %d 90 degrees', $floor->id))
                ->assertExitCode(0);

            // Assert
            $floor->refresh();
            $this->assertSame([-300.0, 100.0, -400.0, 200.0], [
                (float)$floor->ingame_min_x,
                (float)$floor->ingame_min_y,
                (float)$floor->ingame_max_x,
                (float)$floor->ingame_max_y,
            ]);
            foreach ([$facadeFloor, $otherFloor] as $untouchedFloor) {
                $untouchedFloor->refresh();
                $this->assertSame([100.0, 300.0, 200.0, 400.0], [
                    (float)$untouchedFloor->ingame_min_x,
                    (float)$untouchedFloor->ingame_min_y,
                    (float)$untouchedFloor->ingame_max_x,
                    (float)$untouchedFloor->ingame_max_y,
                ]);
            }
        } finally {
            Floor::query()->whereIn('dungeon_id', [$dungeon->id, $otherDungeon->id])->delete();
            Dungeon::query()->whereKey([$dungeon->id, $otherDungeon->id])->delete();
        }
    }

    #[Test]
    public function handle_givenUnknownDungeonKey_returnsModelNotFound(): void
    {
        // Arrange
        $this->expectException(ModelNotFoundException::class);

        // Act
        $this->artisan('mapping:rotateingamecoords', ['dungeon' => 'rotate_ingame_coords_does_not_exist'])->run();
    }

    private function createDungeon(string $key): Dungeon
    {
        return Dungeon::create([
            'expansion_id'     => Expansion::ALL[Expansion::EXPANSION_CLASSIC],
            'active'           => 0,
            'speedrun_enabled' => false,
            'zone_id'          => 0,
            'map_id'           => 0,
            'mdt_id'           => 0,
            'name'             => sprintf('dungeons.%s.name', $key),
            'key'              => $key,
            'slug'             => $key,
        ]);
    }

    private function createFloor(Dungeon $dungeon, bool $facade, int $minX, int $maxX, int $minY, int $maxY): Floor
    {
        return Floor::create([
            'dungeon_id'   => $dungeon->id,
            'name'         => 'floor',
            'index'        => $facade ? 2 : 1,
            'default'      => !$facade,
            'facade'       => $facade,
            'ingame_min_x' => $minX,
            'ingame_max_x' => $maxX,
            'ingame_min_y' => $minY,
            'ingame_max_y' => $maxY,
        ]);
    }
}
