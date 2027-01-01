<?php

namespace Tests\Unit\App\Models;

use App\Models\Dungeon;
use App\Models\Season;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Models')]
final class SeasonHasDungeonTest extends PublicTestCase
{
    #[Test]
    public function hasDungeon_givenLoadedDungeons_answersFromThem(): void
    {
        // Arrange - a query would throw, there is no database here
        $dungeon      = new Dungeon()->forceFill(['id' => 1]);
        $otherDungeon = new Dungeon()->forceFill(['id' => 2]);
        $season       = new Season()->setRelation('dungeons', new Collection([$dungeon]));

        // Act
        $hasDungeon      = $season->hasDungeon($dungeon);
        $hasOtherDungeon = $season->hasDungeon($otherDungeon);

        // Assert
        $this->assertTrue($hasDungeon);
        $this->assertFalse($hasOtherDungeon);
    }
}
