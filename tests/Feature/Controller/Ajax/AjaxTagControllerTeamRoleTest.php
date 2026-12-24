<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * What each role in a team may do with that team's tags, on a team route somebody else wrote and on their own.
 */
#[Group('Controller')]
#[Group('Tag')]
#[Group('Team')]
#[Group(Tier::FULL)]
final class AjaxTagControllerTeamRoleTest extends AjaxPublicTestCase
{
    private const SITE_ADMIN = 'site admin';

    private Team $team;

    private User $author;

    private User $actor;

    private DungeonRoute $dungeonRoute;

    private DungeonRoute $otherDungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::create([
            'name'        => sprintf('Ajax tag team role test %s', uniqid()),
            'public_key'  => Team::generateRandomPublicKey(),
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
            'description' => 'Created by AjaxTagControllerTeamRoleTest',
        ]);

        $this->author = $this->createUser(Role::ROLE_USER);
        $this->team->addMember($this->author, TeamUserRole::Collaborator);

        $this->dungeonRoute      = $this->createTeamRoute($this->author);
        $this->otherDungeonRoute = $this->createTeamRoute($this->author);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->dungeonRoute->delete();
            $this->otherDungeonRoute->delete();
            $this->team->delete();
            $this->author->delete();
            if (isset($this->actor)) {
                $this->actor->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    #[DataProvider('tagManagerProvider')]
    public function updateAll_givenModeratorOrHigher_renamesAndRecoloursEveryUse(string $role): void
    {
        // Arrange
        $this->actAs($role);
        $tag      = $this->createTeamTag($this->dungeonRoute);
        $otherTag = $this->createTeamTag($this->otherDungeonRoute, $tag->name);
        $newName  = $this->tagName();

        // Act
        $response = $this->put(sprintf('/ajax/tag/%d/all', $tag->id), ['name' => $newName, 'color' => '#ff0000']);

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $newName, 'color' => '#ff0000']);
        $this->assertDatabaseHas('tags', ['id' => $otherTag->id, 'name' => $newName, 'color' => '#ff0000']);
    }

    #[Test]
    #[DataProvider('tagUserProvider')]
    public function updateAll_givenLowerThanModerator_returnsForbiddenAndKeepsTheTag(string $role): void
    {
        // Arrange - the tag is on a route the actor wrote, so they may edit the route it is on
        $this->actAs($role);
        $ownRoute = $this->createTeamRoute($this->actor);

        try {
            $tag = $this->createTeamTag($ownRoute);

            // Act
            $response = $this->put(sprintf('/ajax/tag/%d/all', $tag->id), ['name' => $this->tagName(), 'color' => '#ff0000']);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $tag->name, 'color' => null]);
        } finally {
            $ownRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('tagManagerProvider')]
    public function deleteAll_givenModeratorOrHigher_deletesEveryUse(string $role): void
    {
        // Arrange
        $this->actAs($role);
        $tag      = $this->createTeamTag($this->dungeonRoute);
        $otherTag = $this->createTeamTag($this->otherDungeonRoute, $tag->name);

        // Act
        $response = $this->delete(sprintf('/ajax/tag/%d/all', $tag->id));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        $this->assertDatabaseMissing('tags', ['id' => $otherTag->id]);
    }

    #[Test]
    #[DataProvider('tagUserProvider')]
    public function deleteAll_givenLowerThanModerator_returnsForbiddenAndKeepsTheTag(string $role): void
    {
        // Arrange - the tag is on a route the actor wrote, so they may edit the route it is on
        $this->actAs($role);
        $ownRoute = $this->createTeamRoute($this->actor);

        try {
            $tag = $this->createTeamTag($ownRoute);

            // Act
            $response = $this->delete(sprintf('/ajax/tag/%d/all', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'model_id' => $ownRoute->id]);
        } finally {
            $ownRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('tagManagerProvider')]
    public function store_givenANewNameAsModeratorOrHigher_createsTheTag(string $role): void
    {
        // Arrange
        $this->actAs($role);
        $name = $this->tagName();

        // Act
        $response = $this->storeTeamTag($this->dungeonRoute, $name);

        // Assert
        $response->assertSuccessful();
        $this->assertDatabaseHas('tags', [
            'name'          => $name,
            'context_id'    => $this->team->id,
            'context_class' => Team::class,
            'model_id'      => $this->dungeonRoute->id,
        ]);
    }

    #[Test]
    #[DataProvider('tagUserProvider')]
    public function store_givenANewNameAsLowerThanModerator_returnsForbiddenAndCreatesNothing(string $role): void
    {
        // Arrange - on their own route, which every role may edit
        $this->actAs($role);
        $ownRoute = $this->createTeamRoute($this->actor);
        $name     = $this->tagName();

        try {
            // Act
            $response = $this->storeTeamTag($ownRoute, $name);

            // Assert
            $response->assertForbidden();
            $response->assertJsonPath('message', __('policy.manage_team_tags_moderator_only'));
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $ownRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('tagUserProvider')]
    public function store_givenAnExistingNameOnTheirOwnRoute_putsTheTagOnTheRoute(string $role): void
    {
        // Arrange
        $this->actAs($role);
        $ownRoute = $this->createTeamRoute($this->actor);
        $tag      = $this->createTeamTag(null, null, '#00ff00');

        try {
            // Act
            $response = $this->storeTeamTag($ownRoute, strtoupper($tag->name));

            // Assert - the team's own spelling and colour, not the ones typed in
            $response->assertSuccessful();
            $stored = Tag::query()->where('context_id', $this->team->id)->where('model_id', $ownRoute->id)->sole();
            $this->assertSame($tag->name, $stored->name);
            $this->assertSame('#00ff00', $stored->color);
        } finally {
            $ownRoute->delete();
        }
    }

    #[Test]
    public function store_givenAnExistingNameOnATeammatesRouteAsCollaborator_putsTheTagOnTheRoute(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Collaborator->value);
        $tag = $this->createTeamTag(null);

        // Act
        $response = $this->storeTeamTag($this->dungeonRoute, $tag->name);

        // Assert
        $response->assertSuccessful();
        $this->assertDatabaseHas('tags', ['name' => $tag->name, 'context_id' => $this->team->id, 'model_id' => $this->dungeonRoute->id]);
    }

    #[Test]
    public function store_givenAnExistingNameOnATeammatesRouteAsMember_returnsForbidden(): void
    {
        // Arrange - a plain member may not edit a teammate's route
        $this->actAs(TeamUserRole::Member->value);
        $tag = $this->createTeamTag(null);

        // Act
        $response = $this->storeTeamTag($this->dungeonRoute, $tag->name);

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseMissing('tags', ['context_id' => $this->team->id, 'model_id' => $this->dungeonRoute->id]);
    }

    #[Test]
    public function delete_givenATagOtherRoutesUseAsCollaborator_takesItOffThisRouteOnly(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Collaborator->value);
        $tag      = $this->createTeamTag($this->dungeonRoute);
        $otherTag = $this->createTeamTag($this->otherDungeonRoute, $tag->name);

        // Act
        $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        $this->assertDatabaseHas('tags', ['id' => $otherTag->id, 'model_id' => $this->otherDungeonRoute->id]);
    }

    #[Test]
    public function delete_givenTheLastUseOfATagAsCollaborator_takesItOffTheRouteAndKeepsItInTheTeam(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Collaborator->value);
        $tag = $this->createTeamTag($this->dungeonRoute);

        // Act
        $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

        // Assert
        $response->assertNoContent();
        $this->assertFalse($this->dungeonRoute->tagsTeam()->exists());
        $this->assertSame([$tag->name], $this->team->getAvailableTags()->pluck('name')->all());
    }

    #[Test]
    public function delete_givenTheOtherUseIsTakenOffWhileItWaits_keepsTheTagInTheTeam(): void
    {
        // Arrange - another request takes the other use off, and this one gets the team's lock after it
        $this->actAs(TeamUserRole::Collaborator->value);
        $tag      = $this->createTeamTag($this->dungeonRoute);
        $otherTag = $tag->replicate();
        $otherTag->save();
        DB::listen(static function (QueryExecuted $query) use ($otherTag): void {
            if (str_contains($query->sql, 'from `teams`') && str_ends_with($query->sql, 'for update')) {
                Tag::query()->whereKey($otherTag->id)->delete();
            }
        });

        // Act
        $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'model_id' => null]);
    }

    #[Test]
    #[DataProvider('tagManagerProvider')]
    public function delete_givenTheLastUseOfATagAsModeratorOrHigher_deletesTheTag(string $role): void
    {
        // Arrange
        $this->actAs($role);
        $tag = $this->createTeamTag($this->dungeonRoute);

        // Act
        $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
    }

    #[Test]
    public function delete_givenThePersonalTagOfATeammateOnTheirRoute_returnsForbiddenAndKeepsTheTag(): void
    {
        // Arrange - a collaborator may edit the route itself
        $this->actAs(TeamUserRole::Collaborator->value);
        $tag = Tag::create([
            'context_id'      => $this->author->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $this->dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => $this->tagName(),
            'color'           => null,
        ]);
        $this->assertTrue($this->dungeonRoute->mayUserEdit($this->actor));

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        } finally {
            Tag::whereKey($tag->id)->delete();
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tagManagerProvider(): array
    {
        return [
            'moderator'  => [TeamUserRole::Moderator->value],
            'team admin' => [TeamUserRole::Admin->value],
            'site admin' => [self::SITE_ADMIN],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tagUserProvider(): array
    {
        return [
            'member'       => [TeamUserRole::Member->value],
            'collaborator' => [TeamUserRole::Collaborator->value],
        ];
    }

    /**
     * @param string $role A team role, or SITE_ADMIN for a site admin who is not in the team.
     */
    private function actAs(string $role): void
    {
        $this->actor = $this->createUser($role === self::SITE_ADMIN ? Role::ROLE_ADMIN : Role::ROLE_USER);
        if ($role !== self::SITE_ADMIN) {
            $this->team->addMember($this->actor, TeamUserRole::from($role));
        }

        $this->actingAs($this->actor);
    }

    private function createUser(string $siteRole): User
    {
        $user = User::factory()->create(['public_key' => User::generateRandomPublicKey()]);
        $user->addRole($siteRole);

        return $user;
    }

    private function createTeamRoute(User $author): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'team_id'            => $this->team->id,
            'published_state_id' => PublishedState::ALL[PublishedState::TEAM],
            'expires_at'         => null,
        ]);
    }

    private function createTeamTag(?DungeonRoute $dungeonRoute, ?string $name = null, ?string $color = null): Tag
    {
        return Tag::create([
            'context_id'      => $this->team->id,
            'context_class'   => Team::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM],
            'model_id'        => $dungeonRoute?->id,
            'model_class'     => $dungeonRoute === null ? null : DungeonRoute::class,
            'name'            => $name ?? $this->tagName(),
            'color'           => $color,
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function storeTeamTag(DungeonRoute $dungeonRoute, string $name): TestResponse
    {
        return $this->postJson('/ajax/tag', [
            'context'       => $this->team->public_key,
            'context_class' => 'team',
            'category'      => TagCategory::DUNGEON_ROUTE_TEAM,
            'model_id'      => $dungeonRoute->public_key,
            'name'          => $name,
        ]);
    }

    private function tagName(): string
    {
        return sprintf('test-team-tag-%s', fake()->uuid());
    }
}
