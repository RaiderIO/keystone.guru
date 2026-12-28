<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\IO\MDT2Codec;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Tier\Tier;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group(Tier::FULL)]
final class MDTImportStringServiceSeasonTest extends MDTImportStringServiceTestBase
{
    use CreatesDungeon;
    use CreatesSeason;

    private const string OLDER       = 'older';
    private const string CURRENT     = 'current';
    private const string UPCOMING    = 'upcoming';
    private const string PLACEHOLDER = 'placeholder';

    /**
     * @param array<int, self::*> $seasonsOfDungeon
     */
    #[Test]
    #[DataProvider('seasonsOfDungeonDataProvider')]
    public function getDungeonRoute_givenSeasonsOfADungeon_storesTheSeasonOfTheAffixGroup(array $seasonsOfDungeon, ?int $mdtWeek, ?string $expectedSeason): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;
        $affixGroups   = [];
        /** @var array<int, SeasonDungeon> $seasonDungeons */
        $seasonDungeons = [];

        try {
            // Arrange
            $placeholderSeason = Season::findOrFail(Season::SEASON_LEGION_TW_S1);
            $currentSeason     = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
            $this->assertNotNull($currentSeason);

            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $mdtId        = (int)Dungeon::query()->max('mdt_id') + 1;
            $dungeon      = $this->createDungeon([
                // MDT only knows its own dungeon keys, and the import finds the dungeon by its MDT id
                'key'    => $dungeonRoute->dungeon->key,
                'mdt_id' => $mdtId,
                'active' => true,
                // Has no season of its own that has started, which an import would fall back to
                'expansion_id' => $placeholderSeason->expansion_id,
            ]);

            /** @var array<string, Season> $seasons */
            $seasons = [];
            foreach ($seasonsOfDungeon as $name) {
                $seasons[$name] = match ($name) {
                    self::OLDER       => $this->createSeason(['affix_group_count' => 1]),
                    self::UPCOMING    => $this->createSeason(['affix_group_count' => 1, 'start' => now()->addWeeks(4)->toDateTimeString()]),
                    self::CURRENT     => $currentSeason,
                    self::PLACEHOLDER => $placeholderSeason,
                };
                $seasonDungeons[] = SeasonDungeon::create(['season_id' => $seasons[$name]->id, 'dungeon_id' => $dungeon->id]);

                if (in_array($name, [self::OLDER, self::UPCOMING], true)) {
                    $affixGroups[] = AffixGroup::create([
                        'season_id'      => $seasons[$name]->id,
                        'expansion_id'   => $seasons[$name]->expansion_id,
                        'seasonal_index' => null,
                        'confirmed'      => true,
                    ]);
                }
            }

            $decoded                               = $this->decode($this->exportDungeonRouteToString($dungeonRoute));
            $decoded['week']                       = $mdtWeek;
            $decoded['value']['currentDungeonIdx'] = $mdtId;
            $decoded['value']['pulls']             = [];
            $decoded['objects']                    = [];

            // Act
            $importedRoute = $this->importStringToDungeonRoute(new MDT2Codec()->encode($decoded));

            // Assert
            $expectedSeasonId = $expectedSeason === null ? null : $seasons[$expectedSeason]->id;
            $this->assertSame(
                ['season' => $expectedSeasonId, 'seasons of the affix groups' => $expectedSeasonId === null ? [] : [$expectedSeasonId]],
                ['season' => $importedRoute->season_id, 'seasons of the affix groups' => $importedRoute->affixes()->pluck('season_id')->all()],
            );
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
            foreach ([...$affixGroups, ...$seasonDungeons] as $model) {
                $model->delete();
            }
        }
    }

    /**
     * @return array<string, array{0: array<int, self::*>, 1: int|null, 2: self::*|null}>
     */
    public static function seasonsOfDungeonDataProvider(): array
    {
        return [
            'upcoming'                      => [[self::UPCOMING], 1, self::UPCOMING],
            'upcoming, no week'             => [[self::UPCOMING], null, self::UPCOMING],
            'older and upcoming'            => [[self::OLDER, self::UPCOMING], 1, self::UPCOMING],
            'older and upcoming, no week'   => [[self::OLDER, self::UPCOMING], null, self::UPCOMING],
            'current and upcoming'          => [[self::CURRENT, self::UPCOMING], 1, self::CURRENT],
            'current and upcoming, no week' => [[self::CURRENT, self::UPCOMING], null, self::UPCOMING],
            'current'                       => [[self::CURRENT], 1, self::CURRENT],
            'current, no week'              => [[self::CURRENT], null, self::CURRENT],
            'older'                         => [[self::OLDER], 1, self::OLDER],
            'older, no week'                => [[self::OLDER], null, self::OLDER],
            'far-future placeholder'        => [[self::PLACEHOLDER], 1, null],
        ];
    }
}
