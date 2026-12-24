<?php

namespace Tests\Feature\App\Models;

use App\Models\SeasonDungeon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;

#[Group('Season')]
final class SeasonTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    #[Test]
    public function syncDungeons_givenADungeonWithAPinnedMappingVersion_keepsThePin(): void
    {
        // Arrange
        $pinnedDungeon    = $this->createDungeon();
        $addedDungeon     = $this->createDungeon();
        $mappingVersionId = $pinnedDungeon->getCurrentMappingVersionOrFail()->id;
        $season           = $this->createSeason(dungeonIds: [$pinnedDungeon->id]);
        SeasonDungeon::query()->where('season_id', $season->id)->firstOrFail()->update(['mapping_version_id' => $mappingVersionId]);

        // Act
        $season->syncDungeons([$pinnedDungeon->id, $addedDungeon->id]);

        // Assert
        $this->assertSame([
            $pinnedDungeon->id => $mappingVersionId,
            $addedDungeon->id  => null,
        ], $season->seasonDungeons()->orderBy('id')->pluck('mapping_version_id', 'dungeon_id')->all());
    }
}
