<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\IO\MDT2Codec;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Tier\Tier;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group(Tier::FULL)]
final class MDTImportStringServiceSeasonMembershipTest extends MDTImportStringServiceTestBase
{
    use CreatesDungeon;

    #[Test]
    #[DataProvider('seasonMembershipDataProvider')]
    public function getDungeonRoute_givenAKeyLevelAndAWeek_storesThemOnlyForADungeonOfASeason(bool $hasBeenInSeason, ?int $expectedLevel, int $expectedAffixGroups): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute          = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $decoded               = $this->decode($this->exportDungeonRouteToString($dungeonRoute));
            $decoded['difficulty'] = 17;
            $decoded['week']       = 1;
            if (!$hasBeenInSeason) {
                $mdtId = (int)Dungeon::query()->max('mdt_id') + 1;
                // MDT only knows its own dungeon keys, and the import finds the dungeon by its MDT id
                $this->createDungeon([
                    'key'    => $dungeonRoute->dungeon->key,
                    'mdt_id' => $mdtId,
                    'active' => true,
                    // An import falls back to the affixes of the expansion's current season
                    'expansion_id' => app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion())?->expansion_id,
                ]);
                $decoded['value']['currentDungeonIdx'] = $mdtId;
                $decoded['value']['pulls']             = [];
                $decoded['objects']                    = [];
            }

            // Act
            $importedRoute = $this->importStringToDungeonRoute(new MDT2Codec()->encode($decoded));

            // Assert
            $this->assertSame(
                [$expectedLevel, $expectedLevel, $expectedAffixGroups],
                [$importedRoute->level_min, $importedRoute->level_max, $importedRoute->affixGroups()->count()],
            );
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    /**
     * @return array<string, array{0: bool, 1: int|null, 2: int}>
     */
    public static function seasonMembershipDataProvider(): array
    {
        return [
            'dungeon of a season'     => [true, 17, 1],
            'dungeon outside seasons' => [false, null, 0],
        ];
    }
}
