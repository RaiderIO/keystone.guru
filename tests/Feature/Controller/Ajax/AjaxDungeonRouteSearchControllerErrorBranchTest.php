<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteSearchServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Teapot\StatusCode;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * What the map's route search sidebar gets back when the search or the map context build throws.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteSearchControllerErrorBranchTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function get_givenTheSearchThrows_returnsInternalServerErrorWithAGenericMessageAndReportsIt(): void
    {
        // Arrange
        Exceptions::fake();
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
        $this->assertSame(['message' => __('controller.generic.error.unexpected')], $response->json());
        Exceptions::assertReported(static fn(RuntimeException $exception) => $exception->getMessage() === 'search failed');
    }

    #[Test]
    public function getMapContext_givenTheMapContextBuildThrows_returnsInternalServerErrorWithAGenericMessageAndReportsIt(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        Exceptions::fake();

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
            $this->assertSame(['message' => __('controller.generic.error.unexpected')], $response->json());
            Exceptions::assertReported(static fn(RuntimeException $exception) => $exception->getMessage() === 'map context failed');
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }
}
