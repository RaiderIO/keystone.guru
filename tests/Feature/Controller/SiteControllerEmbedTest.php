<?php

namespace Tests\Feature\Controller;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Embed')]
#[Group(Tier::FULL)]
final class SiteControllerEmbedTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function embed_givenPublishedRoute_rendersTheEmbedIframe(): void
    {
        // Arrange
        $author = $this->createUser();
        $route  = $this->createRoute($author, PublishedState::WORLD, null);

        try {
            // Act
            $response = $this->get(route('misc.embed', ['dungeonRoute' => $route]));

            // Assert
            $response->assertOk();
            $response->assertSee('id="ksg_iframe"', false);
        } finally {
            $route->delete();
            $author->delete();
        }
    }

    #[Test]
    public function embed_givenRouteTheViewerMayNotView_returnsForbidden(): void
    {
        // Arrange
        $author = $this->createUser();
        $route  = $this->createRoute($author, PublishedState::UNPUBLISHED, null);

        try {
            // Act
            $response = $this->get(route('misc.embed', ['dungeonRoute' => $route]));

            // Assert
            $response->assertForbidden();
            $response->assertDontSee('id="ksg_iframe"', false);
        } finally {
            $route->delete();
            $author->delete();
        }
    }

    #[Test]
    public function embed_givenSandboxRoute_returnsForbidden(): void
    {
        // Arrange
        $author = $this->createUser();
        $route  = $this->createRoute($author, PublishedState::WORLD, Carbon::now()->addDay());

        try {
            // Act
            $response = $this->actingAs($author)->get(route('misc.embed', ['dungeonRoute' => $route]));

            // Assert
            $response->assertForbidden();
            $response->assertDontSee('id="ksg_iframe"', false);
        } finally {
            $route->delete();
            $author->delete();
        }
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);
        $user->legal_agreed = true;
        $user->save();

        return $user;
    }

    private function createRoute(User $author, string $publishedState, ?Carbon $expiresAt): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, minActiveFloors: 1, requireDefaultFloor: true);

        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $author->id,
            'title'              => sprintf('Embed test %s', Str::random(12)),
            'expires_at'         => $expiresAt,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ]);
    }
}
