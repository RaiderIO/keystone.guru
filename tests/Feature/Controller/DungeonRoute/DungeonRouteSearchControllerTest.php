<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteSearchControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[Test]
    public function searchByDungeon_givenDungeonWithCurrentMappingVersion_rendersDefaultFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);
        $gameVersion                = GameVersion::findOrFail($mappingVersion->game_version_id);
        /** @var Floor $expectedFloor */
        $expectedFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('floor', static fn(Floor $floor) => $floor->id === $expectedFloor->id);
    }

    #[Test]
    public function searchByDungeon_givenGuest_passesTheRouteLimitMappingVersionAndCompareUrlToTheSidebarAndRendersTheLegendAndLink(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);
        $gameVersion                = GameVersion::findOrFail($mappingVersion->game_version_id);

        // Act
        $response = $this->get(route('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('routeCompare', [
            'maxRoutes'        => config('keystoneguru.dungeon_route_compare.max_routes'),
            'mappingVersionId' => $mappingVersion->id,
            'compareUrl'       => route('dungeonroute.compare', [
                'dungeon'   => $dungeon,
                'routeKeys' => '_routekeys_',
            ]),
            'compareUrlRouteKeys'  => '_routekeys_',
            'hiddenQueryParameter' => 'hidden',
        ]);
        $response->assertSee(sprintf(
            '"routeCompare":{"maxRoutes":%d,"mappingVersionId":%d,',
            config('keystoneguru.dungeon_route_compare.max_routes'),
            $mappingVersion->id,
        ), false);
        $response->assertSee('"compareLinkSelector":"#dungeonroute_search_compare_link"', false);
        $response->assertSee('id="dungeonroute_search_compare_link"', false);
        $response->assertSee('id="route_legend"', false);
    }

    #[Test]
    public function searchByDungeon_givenDungeonWithoutMappingVersionForGameVersion_redirectsToGameVersionDungeonContext(): void
    {
        // Arrange
        $dungeon     = $this->createDungeon(['active' => true], withMappingVersion: false);
        $gameVersion = GameVersion::getDefaultGameVersion();

        // Act
        $response = $this->get(route('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.dungeonroute.search.gameversion', [
            'gameVersion' => $gameVersion,
        ]));
    }
}
