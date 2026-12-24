<?php

namespace Tests\Feature\Controller\Map;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The embeds take a `mapFacadeStyle` query parameter that overrides the viewer's own style for the whole request. The
 * page's `parameters` blob echoes the raw query value and the controllers hand the raw value to the view as well, so
 * the assertions pin the adjacent map option keys and the floor the request resolved through the overridden style.
 */
#[Group('Controller')]
#[Group('MapFacadeStyle')]
#[Group(Tier::FULL)]
final class MapFacadeStyleOverrideTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string SPLIT_FLOORS_OPTIONS = '"mapFacadeStyle":"split_floors","mapFacadeStyleForMappingVersion":"split_floors"';

    private const string FACADE_OPTIONS = '"mapFacadeStyle":"facade","mapFacadeStyleForMappingVersion":"facade"';

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        [$this->dungeon, $this->mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        unset($_COOKIE['map_facade_style']);

        parent::tearDown();
    }

    #[Test]
    public function exploreEmbed_givenSplitFloorsParameterForAFacadeUserAndCookie_rendersSplitFloors(): void
    {
        // Arrange
        $user = $this->actingAsUserWithStyle(MapFacadeStyle::Facade);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->exploreEmbedUrl(['mapFacadeStyle' => MapFacadeStyle::SplitFloors->value]));

            // Assert
            $response->assertOk();
            $response->assertSee(self::SPLIT_FLOORS_OPTIONS, false);
            $response->assertViewHas('floor', static fn(Floor $floor): bool => !$floor->facade);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function exploreEmbed_givenNoParameterForASplitFloorsUserWithAFacadeCookie_rendersTheUsersSplitFloors(): void
    {
        // Arrange
        $user = $this->actingAsUserWithStyle(MapFacadeStyle::SplitFloors);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->exploreEmbedUrl([]));

            // Assert
            $response->assertOk();
            $response->assertSee(self::SPLIT_FLOORS_OPTIONS, false);
            $response->assertViewHas('floor', static fn(Floor $floor): bool => !$floor->facade);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function exploreEmbed_givenNoParameterForAGuestWithASplitFloorsCookieOnTheRequest_rendersSplitFloors(): void
    {
        // Act
        $response = $this->withUnencryptedCookie('map_facade_style', MapFacadeStyle::SplitFloors->value)
            ->followingRedirects()
            ->get($this->exploreEmbedUrl([]));

        // Assert
        $response->assertOk();
        $response->assertSee(self::SPLIT_FLOORS_OPTIONS, false);
        $response->assertViewHas('floor', static fn(Floor $floor): bool => !$floor->facade);
    }

    #[Test]
    public function exploreEmbed_givenNoParameterForAFacadeUser_rendersTheFacade(): void
    {
        // Arrange
        $user = $this->actingAsUserWithStyle(MapFacadeStyle::Facade);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->exploreEmbedUrl([]));

            // Assert
            $response->assertOk();
            $response->assertSee(self::FACADE_OPTIONS, false);
            $response->assertViewHas('floor', static fn(Floor $floor): bool => (bool)$floor->facade);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function heatmapEmbed_givenSplitFloorsParameterForAFacadeUserAndCookie_rendersSplitFloors(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled:       true,
            facadeNavigation:    false,
            dungeonActive:       true,
            requireDefaultFloor: true,
            constraint:          static fn(Builder $query) => $query->where('heatmap_enabled', 1),
        );
        $user = $this->actingAsUserWithStyle(MapFacadeStyle::Facade);

        try {
            // Act
            $response = $this->followingRedirects()->get(route('dungeon.heatmap.gameversion.embed', [
                'gameVersion'    => $mappingVersion->gameVersion,
                'dungeon'        => $dungeon,
                'mapFacadeStyle' => MapFacadeStyle::SplitFloors->value,
            ]));

            // Assert
            $response->assertOk();
            $response->assertSee(self::SPLIT_FLOORS_OPTIONS, false);
            $response->assertViewHas('floor', static fn(Floor $floor): bool => !$floor->facade);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function routeEmbed_givenSplitFloorsParameterForAFacadeUserAndCookie_rendersSplitFloors(): void
    {
        // Arrange
        $user  = $this->actingAsUserWithStyle(MapFacadeStyle::Facade);
        $route = DungeonRoute::factory()->create([
            'dungeon_id'         => $this->dungeon->id,
            'mapping_version_id' => $this->mappingVersion->id,
            'author_id'          => $user->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        try {
            // Act
            $response = $this->followingRedirects()->get(route('dungeonroute.embed', [
                'dungeon'        => $this->dungeon,
                'dungeonroute'   => $route,
                'title'          => $route->getTitleSlug(),
                'mapFacadeStyle' => MapFacadeStyle::SplitFloors->value,
            ]));

            // Assert
            $response->assertOk();
            $response->assertSee(self::SPLIT_FLOORS_OPTIONS, false);
            $response->assertViewHas('floor', static fn(Floor $floor): bool => !$floor->facade);
        } finally {
            $route->delete();
            $user->delete();
        }
    }

    private function actingAsUserWithStyle(MapFacadeStyle $mapFacadeStyle): User
    {
        $this->withUnencryptedCookie('map_facade_style', MapFacadeStyle::Facade->value);
        $this->app['request']->cookies->set('map_facade_style', MapFacadeStyle::Facade->value);
        $user = User::factory()->create(['map_facade_style' => $mapFacadeStyle]);
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param array<string, string> $query
     */
    private function exploreEmbedUrl(array $query): string
    {
        return route('dungeon.explore.gameversion.embed', [
            'gameVersion' => $this->mappingVersion->gameVersion,
            'dungeon'     => $this->dungeon,
            ...$query,
        ]);
    }
}
