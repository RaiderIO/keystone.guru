<?php

namespace Tests\Feature\Controller;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * The mapFacadeStyle embed query parameter and the js-gen path segment take the MapFacadeStyle values, and the map's
 * JS options keep receiving them as the same strings.
 */
#[Group('Controller')]
final class MapFacadeStyleParameterTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function embed_givenASplitFloorsMapFacadeStyleParameter_rendersSplitFloorsInTheMapOptions(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'        => $route->dungeon,
                'dungeonroute'   => $route,
                'title'          => $route->getTitleSlug(),
                'mapFacadeStyle' => MapFacadeStyle::SplitFloors->value,
            ]));

            // Assert
            $response->assertOk();
            $response->assertSee('"mapFacadeStyle":"split_floors","mapFacadeStyleForMappingVersion":"split_floors"', false);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function embed_givenAnUnknownMapFacadeStyleParameter_returnsAValidationError(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'        => $route->dungeon,
                'dungeonroute'   => $route,
                'title'          => $route->getTitleSlug(),
                'mapFacadeStyle' => 'both',
            ]));

            // Assert
            $response->assertSessionHasErrors('mapFacadeStyle');
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function mapContextMappingVersionData_givenASplitFloorsStyle_returnsTheMappingVersionData(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false);

        // Act
        $response = $this->get(route('js.mapcontext.mapping_version_data', [
            'dungeon'        => $dungeon,
            'mappingVersion' => $mappingVersion,
            'mapFacadeStyle' => MapFacadeStyle::SplitFloors->value,
        ]));

        // Assert
        $response->assertOk();
        $this->assertStringStartsWith('let mapContextMappingVersionData = ', (string)$response->getContent());
    }

    #[Test]
    public function mapContextMappingVersionData_givenAnUnknownStyle_returnsNotFound(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false);

        // Act
        $response = $this->get(route('js.mapcontext.mapping_version_data', [
            'dungeon'        => $dungeon,
            'mappingVersion' => $mappingVersion,
            'mapFacadeStyle' => 'both',
        ]));

        // Assert
        $response->assertNotFound();
    }

    private function createRoute(User $owner): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);

        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }
}
