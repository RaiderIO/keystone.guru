<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Season\Dtos\SeasonWeek;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Database\Factories\FloorFactory;
use Illuminate\Support\Facades\Cache;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('MapContext')]
final class MapContextDungeonExploreTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // RemembersToFile writes to the `tmp_file` file store, which survives between test runs -
        // without this the assertions below could run against a payload built by older code.
        Cache::store('tmp_file')->flush();
    }

    /**
     * The heatmap's week filter turns its selection into the minPeriod/maxPeriod that are handed to Raider.IO
     * verbatim, so the periods it reads out of the map context must be the ones SeasonService computed - not a
     * week index added to the season's start period, which is off by one for any season whose raw start date
     * already falls on or after the region's reset (#4456).
     */
    #[Test]
    public function toArray_givenDungeonWithASeason_exposesTheSeasonWeeksTheServiceComputed(): void
    {
        // Arrange
        $seasonService = app(SeasonServiceInterface::class);
        $region        = GameServerRegion::getUserOrDefaultRegion(null);

        [$dungeon, $mappingVersion, $season] = $this->findDungeon(
            challengeMode: true,
            resolve:       static fn(Dungeon $dungeon) => $seasonService->getMostRecentSeasonForDungeon($dungeon),
        );

        $expected = $seasonService->getSeasonWeeks($season, $region)
            ->map(static fn(SeasonWeek $seasonWeek): array => [
                'week'   => $seasonWeek->week,
                'period' => $seasonWeek->period,
                'start'  => $seasonWeek->start->toDateString(),
            ])
            ->values()
            ->all();

        // Act
        $seasonWeeks = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore($dungeon, $mappingVersion, MapFacadeStyle::SplitFloors, $region)
            ->toArray()['seasonWeeks'];

        // Assert
        $this->assertNotEmpty($seasonWeeks);
        $this->assertSame($expected, $seasonWeeks);
    }

    #[Test]
    public function toArray_givenEuropeRegion_exposesTheSeasonWeeksOfThatRegion(): void
    {
        // Arrange
        $seasonService = app(SeasonServiceInterface::class);
        $europe        = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::EUROPE]);
        $defaultRegion = GameServerRegion::getUserOrDefaultRegion(null);

        [$dungeon, $mappingVersion, $season] = $this->findDungeon(
            challengeMode: true,
            resolve:       static fn(Dungeon $dungeon) => $seasonService->getMostRecentSeasonForDungeon($dungeon),
        );

        $toArray = static fn(GameServerRegion $region): array => $seasonService->getSeasonWeeks($season, $region)
            ->map(static fn(SeasonWeek $seasonWeek): array => [
                'week'   => $seasonWeek->week,
                'period' => $seasonWeek->period,
                'start'  => $seasonWeek->start->toDateString(),
            ])
            ->values()
            ->all();

        $expected = $toArray($europe);
        $this->assertNotSame($toArray($defaultRegion), $expected, 'The regions must differ for this test to discriminate');

        // Act
        $seasonWeeks = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore($dungeon, $mappingVersion, MapFacadeStyle::SplitFloors, $europe)
            ->toArray()['seasonWeeks'];

        // Assert
        $this->assertSame($expected, $seasonWeeks);
    }

    #[Test]
    public function toArray_givenAnEarlierSeason_exposesTheWeeksAndAffixesOfThatSeason(): void
    {
        // Arrange
        $seasonService  = app(SeasonServiceInterface::class);
        $region         = GameServerRegion::getDefaultRegion();
        $dungeon        = Dungeon::query()->where('key', DungeonKey::ARA_KARA_CITY_OF_ECHOES->value)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail();
        $season         = Season::query()->findOrFail(Season::SEASON_TWW_S1);

        // Act
        $result = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore($dungeon, $mappingVersion, MapFacadeStyle::SplitFloors, $region, season: $season)
            ->toArray();

        // Assert
        $this->assertSame(
            $seasonService->getSeasonWeeks($season, $region)->map(static fn(SeasonWeek $seasonWeek): int => $seasonWeek->period)->values()->all(),
            array_column($result['seasonWeeks'], 'period'),
        );
        $this->assertSame(
            app(SeasonAffixGroupServiceInterface::class)->getFeaturedAffixes($season)->pluck('id')->all(),
            array_column($result['featuredAffixes']->toArray(), 'id'),
        );
    }

    /**
     * The week dropdown's options are built from the most recent season, and the server filters against that
     * same season - so the periods must be resolved from it too. getActiveSeasonForDungeon() prefers an upcoming season,
     * whose weeks are not in the dropdown at all.
     */
    #[Test]
    public function toArray_givenDungeonWithASeason_resolvesPeriodsAgainstTheMostRecentSeason(): void
    {
        // Arrange
        $seasonService = app(SeasonServiceInterface::class);
        $region        = GameServerRegion::getUserOrDefaultRegion(null);

        [$dungeon, $mappingVersion, $season] = $this->findDungeon(
            challengeMode: true,
            resolve:       static fn(Dungeon $dungeon) => $seasonService->getMostRecentSeasonForDungeon($dungeon),
        );

        $firstSeasonWeek = $seasonService->getSeasonWeeks($season, $region)->firstOrFail();

        // Act
        $seasonWeeks = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore($dungeon, $mappingVersion, MapFacadeStyle::SplitFloors, $region)
            ->toArray()['seasonWeeks'];

        // Assert
        $this->assertNotEmpty($seasonWeeks);
        $this->assertSame(1, $seasonWeeks[0]['week']);
        $this->assertSame($firstSeasonWeek->period, $seasonWeeks[0]['period']);
    }

    #[Test]
    public function toArray_givenNavigationGameVersion_exposesTheNavigableDungeonStartsKeyedById(): void
    {
        // Arrange
        $gameVersion                                        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        [$continent, $target, $navigableStart, $inertStart] = $this->createContinentWithStarts($gameVersion);

        // Act
        $dungeonStartNavigation = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore(
                $continent,
                $continent->mappingVersions()->firstOrFail(),
                MapFacadeStyle::SplitFloors,
                GameServerRegion::getUserOrDefaultRegion(null),
                $gameVersion,
            )
            ->toArray()['dungeonStartNavigation'];

        // Assert
        $this->assertSame([
            $navigableStart->id => [
                'backLink'    => false,
                'dungeonName' => $target->name,
                'url'         => route('dungeon.explore.gameversion.start.navigate', [
                    'gameVersion'  => $gameVersion,
                    'dungeonStart' => $navigableStart,
                ]),
            ],
        ], $dungeonStartNavigation);
        $this->assertArrayNotHasKey($inertStart->id, $dungeonStartNavigation);
    }

    #[Test]
    public function toArray_givenNoNavigationGameVersion_exposesNoDungeonStartNavigation(): void
    {
        // Arrange
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        [$continent] = $this->createContinentWithStarts($gameVersion);

        // Act
        $dungeonStartNavigation = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore(
                $continent,
                $continent->mappingVersions()->firstOrFail(),
                MapFacadeStyle::SplitFloors,
                GameServerRegion::getUserOrDefaultRegion(null),
            )
            ->toArray()['dungeonStartNavigation'];

        // Assert
        $this->assertSame([], $dungeonStartNavigation);
    }

    #[Test]
    public function toArray_givenNavigationGameVersion_returnsDungeonTransportNavigation(): void
    {
        // Arrange
        $gameVersion                                                = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        [$continent, $target, $navigableTransport, $inertTransport] = $this->createContinentWithTransports($gameVersion);

        // Act
        $dungeonTransportNavigation = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore(
                $continent,
                $continent->mappingVersions()->firstOrFail(),
                MapFacadeStyle::SplitFloors,
                GameServerRegion::getUserOrDefaultRegion(null),
                $gameVersion,
            )
            ->toArray()['dungeonTransportNavigation'];

        // Assert
        $this->assertSame([
            $navigableTransport->id => [
                'dungeonName' => $target->name,
                'floorName'   => 'Test Harbor',
                'url'         => route('dungeon.explore.gameversion.transport.navigate', [
                    'gameVersion'      => $gameVersion,
                    'dungeonTransport' => $navigableTransport,
                ]),
            ],
        ], $dungeonTransportNavigation);
        $this->assertArrayNotHasKey($inertTransport->id, $dungeonTransportNavigation);
    }

    #[Test]
    public function toArray_givenNoNavigationGameVersion_returnsNoDungeonTransportNavigation(): void
    {
        // Arrange
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        [$continent] = $this->createContinentWithTransports($gameVersion);

        // Act
        $dungeonTransportNavigation = app(MapContextServiceInterface::class)
            ->createMapContextDungeonExplore(
                $continent,
                $continent->mappingVersions()->firstOrFail(),
                MapFacadeStyle::SplitFloors,
                GameServerRegion::getUserOrDefaultRegion(null),
            )
            ->toArray()['dungeonTransportNavigation'];

        // Assert
        $this->assertSame([], $dungeonTransportNavigation);
    }

    /**
     * A continent with one transport leading to a dungeon and one leading nowhere; all deleted with the test's dungeons.
     *
     * @return array{Dungeon, Dungeon, DungeonTransport, DungeonTransport}
     */
    private function createContinentWithTransports(GameVersion $gameVersion): array
    {
        $continent = $this->createDungeon(['active' => true], mappingVersionAttributes: ['game_version_id' => $gameVersion->id]);
        $target    = $this->createDungeon(['active' => true], mappingVersionAttributes: ['game_version_id' => $gameVersion->id]);

        $mappingVersionId = $continent->mappingVersions()->firstOrFail()->id;
        $floorId          = $continent->floors()->firstOrFail()->id;

        $navigableTransport = DungeonTransport::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'target_dungeon_id'  => $target->id,
            'link_key'           => 'boat-test',
        ]);
        $inertTransport = DungeonTransport::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'target_dungeon_id'  => null,
            'link_key'           => null,
        ]);

        DungeonTransport::factory()->create([
            'mapping_version_id' => $target->mappingVersions()->firstOrFail()->id,
            'floor_id'           => FloorFactory::new()->createOne([
                'dungeon_id' => $target->id,
                'index'      => 2,
                'name'       => 'Test Harbor',
                'default'    => false,
            ])->id,
            'target_dungeon_id' => null,
            'link_key'          => 'boat-test',
        ]);

        return [$continent, $target, $navigableTransport, $inertTransport];
    }

    /**
     * A continent with one start pointing at a dungeon and one pointing nowhere; all deleted with the test's dungeons.
     *
     * @return array{Dungeon, Dungeon, DungeonStart, DungeonStart}
     */
    private function createContinentWithStarts(GameVersion $gameVersion): array
    {
        $continent = $this->createDungeon(['active' => true], mappingVersionAttributes: ['game_version_id' => $gameVersion->id]);
        $target    = $this->createDungeon(['active' => true], mappingVersionAttributes: ['game_version_id' => $gameVersion->id]);

        $mappingVersionId = $continent->mappingVersions()->firstOrFail()->id;
        $floorId          = $continent->floors()->firstOrFail()->id;

        $navigableStart = DungeonStart::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'target_dungeon_id'  => $target->id,
        ]);
        $inertStart = DungeonStart::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
        ]);

        return [$continent, $target, $navigableStart, $inertStart];
    }
}
