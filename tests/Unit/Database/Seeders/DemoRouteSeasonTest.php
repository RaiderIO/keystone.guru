<?php

namespace Tests\Unit\Database\Seeders;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Seeders')]
final class DemoRouteSeasonTest extends PublicTestCase
{
    #[Test]
    public function demoRoutes_givenTheSeederFiles_haveTheSeasonOfTheirAffixGroupsOrNone(): void
    {
        // Arrange
        $seasonIdByAffixGroupId = array_column($this->readSeederFile('seasondata/affix_groups.json'), 'season_id', 'id');
        $seasonIdsByDungeonId   = [];
        foreach ($this->readSeederFile('seasondata/season_dungeons.json') as $seasonDungeon) {
            $seasonIdsByDungeonId[$seasonDungeon['dungeon_id']][] = $seasonDungeon['season_id'];
        }

        // Act
        $withSeason = $withoutSeason = 0;
        $wrong      = [];
        foreach (glob(database_path('seeders/dungeondata/*/*/dungeonroutes.json')) ?: [] as $file) {
            foreach ($this->readSeederFile(substr($file, strlen(database_path('seeders/')))) as $route) {
                $affixGroupIds = array_column($route['affix_groups'], 'affix_group_id');
                $dungeonSeason = $seasonIdsByDungeonId[$route['dungeon_id']] ?? [];

                if ($dungeonSeason === []) {
                    $withoutSeason++;
                    $isRight = [$route['season_id'], $route['level_min'], $route['level_max'], $affixGroupIds] === [null, null, null, []];
                } else {
                    $withSeason++;
                    $affixSeasonIds = array_unique(array_map(static fn(int $id): int => $seasonIdByAffixGroupId[$id], $affixGroupIds));
                    $isRight        = $affixSeasonIds === [$route['season_id']] && in_array($route['season_id'], $dungeonSeason, true);
                }

                if (!$isRight) {
                    $wrong[] = $route['public_key'];
                }
            }
        }

        // Assert
        $this->assertGreaterThan(0, $withSeason);
        $this->assertGreaterThan(0, $withoutSeason);
        $this->assertSame([], $wrong);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readSeederFile(string $path): array
    {
        return json_decode((string)file_get_contents(database_path(sprintf('seeders/%s', $path))), true, flags: JSON_THROW_ON_ERROR);
    }
}
