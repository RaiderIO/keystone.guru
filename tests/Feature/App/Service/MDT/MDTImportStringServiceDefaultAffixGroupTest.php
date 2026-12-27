<?php

namespace Tests\Feature\App\Service\MDT;

use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
final class MDTImportStringServiceDefaultAffixGroupTest extends MDTImportStringServiceTestBase
{
    #[Test]
    public function getDungeonRoute_givenNoAffixGroupThisWeek_usesTheSeasonsDefaultAffixGroup(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange - getCurrentAffixGroup() of the stub returns null
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $decoded      = $this->decode($this->exportDungeonRouteToString($dungeonRoute));
            $this->assertNotNull($decoded);
            unset($decoded['week']);
            $encodedString = $this->encode($decoded);
            $this->assertNotNull($encodedString);

            $season     = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
            $affixGroup = $season->affixGroups->last();
            $this->assertNotNull($affixGroup);

            $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
            $seasonService->method('getActiveSeasonForDungeon')->willReturn($season);
            $this->app->instance(SeasonServiceInterface::class, $seasonService);

            $seasonAffixGroupService = $this->createStubPublic(SeasonAffixGroupServiceInterface::class);
            $seasonAffixGroupService->method('getCurrentAffixGroup')->willReturn(null);
            $seasonAffixGroupService->method('getDefaultAffixGroup')->willReturn($affixGroup);
            $this->app->instance(SeasonAffixGroupServiceInterface::class, $seasonAffixGroupService);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);

            // Assert
            $this->assertSame(
                [$affixGroup->id],
                DungeonRouteAffixGroup::query()->where('dungeon_route_id', $importedRoute->id)->pluck('affix_group_id')->all(),
            );
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }
}
