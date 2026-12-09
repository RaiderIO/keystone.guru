<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteSearchServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Teapot\StatusCode;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * What the map's route search sidebar gets back when the search or the map context build throws.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
final class AjaxDungeonRouteSearchControllerErrorBranchTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function get_givenTheSearchThrows_returnsInternalServerErrorWithTheMessage(): void
    {
        // Arrange
        [, $mappingVersion] = $this->findDungeon(challengeMode: true, dungeonActive: true);
        $searchService      = Mockery::mock(DungeonRouteSearchServiceInterface::class);
        $searchService->shouldReceive('search')->once()->andThrow(new RuntimeException('search failed'));
        $this->app->instance(DungeonRouteSearchServiceInterface::class, $searchService);

        // Act
        $response = $this->post(sprintf(
            '/ajax/dungeonroute/search/%s/%s',
            $mappingVersion->gameVersion->key,
            $mappingVersion->dungeon->slug,
        ));

        // Assert
        $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
        $this->assertSame(['message' => 'search failed'], $response->json());
    }

    #[Test]
    public function getMapContext_givenTheMapContextBuildThrows_returnsInternalServerErrorWithTheMessage(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user = User::factory()->create();
            $user->addRole(Role::ROLE_USER);
            [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, dungeonActive: true);
            $route                      = DungeonRoute::factory()->create([
                'author_id'          => $user->id,
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
                'expires_at'         => null,
            ]);
            $mapContextService = Mockery::mock(MapContextServiceInterface::class);
            $mapContextService->shouldReceive('createMapContextDungeonRoute')->once()->andThrow(new RuntimeException('map context failed'));
            $this->app->instance(MapContextServiceInterface::class, $mapContextService);
            $this->actingAs($user);

            // Act
            $response = $this->get(sprintf('/ajax/dungeonroute/%s/mapcontext', $route->public_key));

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertSame(['message' => 'map context failed'], $response->json());
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }
}
