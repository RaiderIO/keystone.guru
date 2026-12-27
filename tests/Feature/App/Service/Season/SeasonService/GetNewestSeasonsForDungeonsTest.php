<?php

namespace Tests\Feature\App\Service\Season\SeasonService;

use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('SeasonService')]
#[Group('GetNewestSeasonsForDungeons')]
final class GetNewestSeasonsForDungeonsTest extends PublicTestCase
{
    #[Test]
    public function getNewestSeasonsForDungeons_givenADungeonWithoutAMappingVersionWithSeasons_leavesItOut(): void
    {
        // Arrange - both dungeons are in the season, but only one has a mapping version of a game version with seasons
        $season  = Season::findOrFail(Season::SEASON_TWW_S1);
        $classic = Dungeon::query()
            ->has('mappingVersions')
            ->whereDoesntHave('mappingVersions.gameVersion', static fn(Builder $query) => $query->where('has_seasons', true))
            ->firstOrFail();
        $cityOfThreads = Dungeon::query()->where('key', DungeonKey::CITY_OF_THREADS->value)->firstOrFail();
        $seasonDungeon = SeasonDungeon::create(['season_id' => $season->id, 'dungeon_id' => $classic->id]);

        try {
            // Act
            $result = app(SeasonServiceInterface::class)->getNewestSeasonsForDungeons(collect([$classic->id, $cityOfThreads->id]));

            // Assert
            $this->assertSame([$cityOfThreads->id => $season->id], $result->map->id->all());
        } finally {
            SeasonDungeon::query()->whereKey($seasonDungeon->id)->delete();
        }
    }

    #[Test]
    public function getNewestSeasonsForDungeons_givenDungeonsOfTheSameSeason_sharesTheSeasonWithItsAffixGroups(): void
    {
        // Arrange
        $dungeonIds = Dungeon::query()->whereIn('key', [DungeonKey::CITY_OF_THREADS->value, DungeonKey::THE_STONEVAULT->value])->pluck('id');
        $this->assertCount(2, $dungeonIds);

        // Act
        $result = app(SeasonServiceInterface::class)->getNewestSeasonsForDungeons($dungeonIds);

        // Assert
        $this->assertCount(2, $result);
        $this->assertSame($result->first(), $result->last());
        $this->assertTrue($result->first()?->relationLoaded('affixGroups'));
    }
}
