<?php

namespace Tests\Feature\Controller\Api\V1\APIDungeonRouteThumbnailJobController;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\APIPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APIDungeonRouteThumbnailJob')]
#[Group(Tier::FULL)]
final class APIDungeonRouteThumbnailJobControllerTest extends APIPublicTestCase
{
    #[Test]
    public function show_givenJobOfRouteTheUserMayView_returnsTheJob(): void
    {
        // Arrange
        $owner = null;
        $route = null;
        $job   = null;

        try {
            $owner = $this->createUser();
            $route = $this->createUnpublishedRoute($owner);
            $job   = $this->createThumbnailJob($route);

            // Act
            $response = $this->actingAs($owner)->getJson(route('api.v1.thumbnailjob.show', ['dungeonRouteThumbnailJob' => $job]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('data.id', $job->id);
        } finally {
            $job?->delete();
            $route?->delete();
            $owner?->delete();
        }
    }

    #[Test]
    public function show_givenJobOfRouteTheUserMayNotView_returnsForbidden(): void
    {
        // Arrange
        $owner  = null;
        $viewer = null;
        $route  = null;
        $job    = null;

        try {
            $owner  = $this->createUser();
            $viewer = $this->createUser();
            $route  = $this->createUnpublishedRoute($owner);
            $job    = $this->createThumbnailJob($route);

            // Act
            $response = $this->actingAs($viewer)->getJson(route('api.v1.thumbnailjob.show', ['dungeonRouteThumbnailJob' => $job]));

            // Assert
            $response->assertForbidden();
            $response->assertJson(['success' => false]);
        } finally {
            $job?->delete();
            $route?->delete();
            $viewer?->delete();
            $owner?->delete();
        }
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        return $user;
    }

    private function createUnpublishedRoute(User $owner): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
    }

    private function createThumbnailJob(DungeonRoute $route): DungeonRouteThumbnailJob
    {
        return DungeonRouteThumbnailJob::query()->create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $route->dungeon->floors()->firstOrFail()->id,
            'status'           => DungeonRouteThumbnailJobStatus::Queued,
        ]);
    }
}
