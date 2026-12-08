<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Tag')]
final class AjaxTagControllerTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultHeaders = [
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function delete_givenOwnTag_deletesIt(): void
    {
        $owner = null;
        $tag   = null;

        try {
            // Arrange
            $owner = User::factory()->create();
            $tag   = $this->createUserTagFor($owner);

            // Act
            $response = $this->actingAs($owner)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, users: [$owner]);
        }
    }

    #[Test]
    public function delete_givenAnotherUsersTag_returnsForbidden(): void
    {
        $owner = null;
        $other = null;
        $tag   = null;

        try {
            // Arrange
            $owner = User::factory()->create();
            $other = User::factory()->create();
            $tag   = $this->createUserTagFor($owner);

            // Act
            $response = $this->actingAs($other)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, users: [$other, $owner]);
        }
    }

    #[Test]
    public function delete_givenGuest_returnsForbidden(): void
    {
        // The ajax route group carries no auth middleware on purpose - sandbox routes must work for
        // guests - so the policy is the only thing standing between a guest and someone else's tag.
        $owner = null;
        $tag   = null;

        try {
            // Arrange
            $owner = User::factory()->create();
            $tag   = $this->createUserTagFor($owner);

            // Act
            $response = $this->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, users: [$owner]);
        }
    }

    #[Test]
    public function delete_givenTeamTagAsTeamMember_deletesIt(): void
    {
        $member = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $member = User::factory()->create();
            $team   = $this->createTeam();
            $team->addMember($member, TeamUserRole::Member);
            $route = DungeonRoute::factory()->create(['author_id' => $member->id]);
            $tag   = $this->createTeamTag($team, $route);

            // Act
            $response = $this->actingAs($member)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$member]);
        }
    }

    #[Test]
    public function delete_givenTeamTagOnOwnRouteWhileNotATeamMember_deletesIt(): void
    {
        // Team::removeMember() now drops a leaving member's team tags atomically as part of the
        // same transaction that unassigns their routes (see
        // TeamTest::removeMember_givenTheirOwnTaggedRoute_dropsTheTeamTagWithIt), so a tag can no
        // longer become stranded via "author leaves the team" the way it could when #3864 wrote
        // this test. TagPolicy::edit()'s fallback to the route's own permissions is still needed
        // though: it covers rows that were already orphaned before that fix shipped (see #3866),
        // which this arranges directly - a team tag on a route whose author was
        // never actually a member of the tag's team - to exercise the
        // `Team::find(...)->isUserMember($user) === false` branch without relying on removeMember().
        $author = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = User::factory()->create();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createTeamTag($team, $route);

            // Act
            $response = $this->actingAs($author)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$author]);
        }
    }

    #[Test]
    public function delete_givenTeamTagWhoseTeamNoLongerExists_deletesItRatherThanErroring(): void
    {
        // A dangling context_id used to reach Team::findOrFail() inside TagPolicy and throw a 404 at
        // every caller, which would have made the tag undeletable by anyone once the gate was added.
        $author = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = User::factory()->create();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createTeamTag($team, $route);

            $teamId = $team->id;
            Team::where('id', $teamId)->delete();
            $this->assertNull(Team::find($teamId), 'Arrange failed: team still exists');

            // Act
            $response = $this->actingAs($author)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenOwnUserContext_createsTheTag(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('tags', [
                'name'          => $name,
                'context_id'    => $author->id,
                'context_class' => User::class,
            ]);
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenANameLongerThanItsColumn_returnsValidationErrorAndCreatesNothing(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = str_repeat('a', 256);

            // Act
            $response = $this->actingAs($author)->postJson('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['name']);
            $this->assertDatabaseMissing('tags', ['context_id' => $author->id, 'context_class' => User::class]);
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function updateAll_givenANameLongerThanItsColumn_returnsValidationErrorAndKeepsTheTag(): void
    {
        $author = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($author, $route);

            // Act
            $response = $this->actingAs($author)->putJson(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => str_repeat('a', 256),
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['name']);
            $this->assertSame($tag->name, self::freshModel($tag)->name);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author]);
        }
    }

    #[Test]
    public function updateAll_givenAColorLongerThanItsColumn_returnsValidationErrorAndKeepsTheTag(): void
    {
        $author = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($author, $route);

            // Act
            $response = $this->actingAs($author)->putJson(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $tag->name,
                'color' => str_repeat('a', 256),
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['color']);
            $this->assertSame($tag->color, self::freshModel($tag)->color);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author]);
        }
    }

    #[Test]
    #[DataProvider('nonHexColorProvider')]
    public function updateAll_givenANonHexColor_returnsValidationErrorAndKeepsTheTag(string $color): void
    {
        $author = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($author, $route);

            // Act
            $response = $this->actingAs($author)->putJson(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $tag->name,
                'color' => $color,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['color']);
            $this->assertSame($tag->color, self::freshModel($tag)->color);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author]);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonHexColorProvider(): array
    {
        return [
            'named colour'           => ['red'],
            'hex without hash'       => ['ff0000'],
            'hex with trailing text' => ['#ff0000; width: 100%'],
            'non-hex digits'         => ['#gggggg'],
        ];
    }

    #[Test]
    public function updateAll_givenAShortHexColor_storesIt(): void
    {
        $author = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($author, $route);

            // Act
            $response = $this->actingAs($author)->putJson(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $tag->name,
                'color' => '#AbC',
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertSame('#AbC', self::freshModel($tag)->color);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenTheContextAlreadyUsesTheName_createsTheTagWithTheSameColor(): void
    {
        $author      = null;
        $route       = null;
        $otherRoute  = null;
        $otherAuthor = null;

        try {
            // Arrange - the same name under another user's context must not lend its colour
            $author      = $this->createUserWithUserRole();
            $otherAuthor = $this->createUserWithUserRole();
            $route       = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $otherRoute  = DungeonRoute::factory()->create(['author_id' => $otherAuthor->id]);
            $name        = sprintf('test-tag-%s', fake()->uuid());

            $this->createUserTagFor($otherAuthor, $otherRoute, $name)->update(['color' => '#aaaaaa']);
            $this->createUserTagFor($author, null, $name)->update(['color' => '#123456']);

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('tags', [
                'name'          => $name,
                'context_id'    => $author->id,
                'context_class' => User::class,
                'model_id'      => $route->id,
                'color'         => '#123456',
            ]);
        } finally {
            $this->cleanUpTagsOfUsers([$author, $otherAuthor]);
            $this->cleanUp(route: $route, users: [$author]);
            $this->cleanUp(route: $otherRoute, users: [$otherAuthor]);
        }
    }

    #[Test]
    public function store_givenNoCategory_returnsNotFound(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'model_id'      => $route->public_key,
                'name'          => sprintf('test-tag-%s', fake()->uuid()),
            ]);

            // Assert
            $response->assertNotFound();
        } finally {
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenAnotherUsersContext_returnsForbidden(): void
    {
        $author = null;
        $other  = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $other  = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $other->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $this->cleanUpTagsOfUsers([$author, $other]);
            $this->cleanUp(route: $route, users: [$author, $other]);
        }
    }

    #[Test]
    public function store_givenTeamContextOfATeamTheUserIsAMemberOf_createsTheTag(): void
    {
        $member = null;
        $team   = null;
        $route  = null;

        try {
            // Arrange
            $member = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $team->addMember($member, TeamUserRole::Member);
            $route = DungeonRoute::factory()->create(['author_id' => $member->id]);
            $name  = sprintf('test-team-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($member)->post('/ajax/tag', [
                'context'       => $team->public_key,
                'context_class' => 'team',
                'category'      => TagCategory::DUNGEON_ROUTE_TEAM,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('tags', [
                'name'          => $name,
                'context_id'    => $team->id,
                'context_class' => Team::class,
            ]);
        } finally {
            $this->cleanUpTagsOfTeam($team);
            $this->cleanUp(route: $route, team: $team, users: [$member]);
        }
    }

    #[Test]
    public function store_givenTheTeamCategoryInTheUsersOwnContext_returnsForbidden(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange - both halves are the caller's own; only the pairing is wrong
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-mismatched-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_TEAM,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenThePersonalCategoryInATeamContext_returnsForbidden(): void
    {
        $member = null;
        $team   = null;
        $route  = null;

        try {
            // Arrange - a team the caller really is a member of, paired with the wrong category
            $member = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $team->addMember($member, TeamUserRole::Member);
            $route = DungeonRoute::factory()->create(['author_id' => $member->id]);
            $name  = sprintf('test-mismatched-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($member)->post('/ajax/tag', [
                'context'       => $team->public_key,
                'context_class' => 'team',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $this->cleanUpTagsOfTeam($team);
            $this->cleanUp(route: $route, team: $team, users: [$member]);
        }
    }

    #[Test]
    public function store_givenTeamContextOfATeamTheUserIsNotAMemberOf_returnsForbidden(): void
    {
        $author = null;
        $team   = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-team-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $team->public_key,
                'context_class' => 'team',
                'category'      => TagCategory::DUNGEON_ROUTE_TEAM,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $this->cleanUpTagsOfTeam($team);
            $this->cleanUp(route: $route, team: $team, users: [$author]);
        }
    }

    #[Test]
    public function updateAll_givenOwnTag_renamesIt(): void
    {
        $owner = null;
        $tag   = null;

        try {
            // Arrange
            $owner   = $this->createUserWithUserRole();
            $tag     = $this->createUserTagFor($owner);
            $newName = sprintf('test-tag-renamed-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($owner)->put(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $newName,
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $newName]);
        } finally {
            $this->cleanUp(tag: $tag, users: [$owner]);
        }
    }

    #[Test]
    public function updateAll_givenTagInAnotherUsersContext_returnsForbidden(): void
    {
        $author = null;
        $other  = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $other  = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($other, $route);

            // Act
            $response = $this->actingAs($author)->put(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => sprintf('test-tag-renamed-%s', fake()->uuid()),
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $tag->name]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author, $other]);
        }
    }

    #[Test]
    public function deleteAll_givenTagInAnotherUsersContext_returnsForbidden(): void
    {
        $author = null;
        $other  = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $other  = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createUserTagFor($other, $route);

            // Act
            $response = $this->actingAs($author)->delete(sprintf('/ajax/tag/%d/all', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, users: [$author, $other]);
        }
    }

    #[Test]
    public function updateAll_givenTeamTagAsTeamMember_renamesIt(): void
    {
        $member = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $member = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $team->addMember($member, TeamUser::ROLE_MEMBER);
            $route   = DungeonRoute::factory()->create(['author_id' => $member->id]);
            $tag     = $this->createTeamTag($team, $route);
            $newName = sprintf('test-tag-renamed-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($member)->put(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $newName,
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $newName]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$member]);
        }
    }

    #[Test]
    public function updateAll_givenTeamTagOfATeamTheUserIsNotAMemberOf_returnsForbiddenAndKeepsTheName(): void
    {
        $author = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createTeamTag($team, $route);

            // Act
            $response = $this->actingAs($author)->put(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => sprintf('test-tag-renamed-%s', fake()->uuid()),
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $tag->name]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$author]);
        }
    }

    #[Test]
    public function deleteAll_givenTeamTagOfATeamTheUserIsNotAMemberOf_returnsForbidden(): void
    {
        $author = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createTeamTag($team, $route);

            // Act
            $response = $this->actingAs($author)->delete(sprintf('/ajax/tag/%d/all', $tag->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$author]);
        }
    }

    #[Test]
    public function store_givenATagTheRouteAlreadyHas_returnsConflictAndCreatesNoDuplicate(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-tag-%s', fake()->uuid());
            $this->createUserTagFor($author, $route, $name);

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertConflict();
            $this->assertSame(1, Tag::where('name', $name)->count());
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function updateAll_givenOwnTag_renamesEveryTagWithThatNameInTheSameContextOnly(): void
    {
        $owner      = null;
        $other      = null;
        $route      = null;
        $otherRoute = null;

        try {
            // Arrange
            $owner      = $this->createUserWithUserRole();
            $other      = $this->createUserWithUserRole();
            $route      = DungeonRoute::factory()->create(['author_id' => $owner->id]);
            $otherRoute = DungeonRoute::factory()->create(['author_id' => $owner->id]);
            $name       = sprintf('test-tag-%s', fake()->uuid());
            $tag        = $this->createUserTagFor($owner, $route, $name);
            $siblingTag = $this->createUserTagFor($owner, $otherRoute, $name);
            $foreignTag = $this->createUserTagFor($other, $route, $name);
            $newName    = sprintf('test-tag-renamed-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($owner)->put(sprintf('/ajax/tag/%d/all', $tag->id), [
                'name'  => $newName,
                'color' => '#ff0000',
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => $newName, 'color' => '#ff0000']);
            $this->assertDatabaseHas('tags', ['id' => $siblingTag->id, 'name' => $newName, 'color' => '#ff0000']);
            $this->assertDatabaseHas('tags', ['id' => $foreignTag->id, 'name' => $name]);
        } finally {
            $this->cleanUpTagsOfUsers([$owner, $other]);
            $this->cleanUp(route: $otherRoute);
            $this->cleanUp(route: $route, users: [$owner, $other]);
        }
    }

    #[Test]
    public function deleteAll_givenOwnTag_deletesEveryTagWithThatNameInTheSameContextOnly(): void
    {
        $owner      = null;
        $other      = null;
        $route      = null;
        $otherRoute = null;

        try {
            // Arrange
            $owner      = $this->createUserWithUserRole();
            $other      = $this->createUserWithUserRole();
            $route      = DungeonRoute::factory()->create(['author_id' => $owner->id]);
            $otherRoute = DungeonRoute::factory()->create(['author_id' => $owner->id]);
            $name       = sprintf('test-tag-%s', fake()->uuid());
            $tag        = $this->createUserTagFor($owner, $route, $name);
            $siblingTag = $this->createUserTagFor($owner, $otherRoute, $name);
            $foreignTag = $this->createUserTagFor($other, $route, $name);

            // Act
            $response = $this->actingAs($owner)->delete(sprintf('/ajax/tag/%d/all', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
            $this->assertDatabaseMissing('tags', ['id' => $siblingTag->id]);
            $this->assertDatabaseHas('tags', ['id' => $foreignTag->id]);
        } finally {
            $this->cleanUpTagsOfUsers([$owner, $other]);
            $this->cleanUp(route: $otherRoute);
            $this->cleanUp(route: $route, users: [$owner, $other]);
        }
    }

    #[Test]
    public function store_givenCategoryKey_createsTheTag(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('tags', [
                'name'            => $name,
                'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
                'context_id'      => $author->id,
                'context_class'   => User::class,
            ]);
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function store_givenUnknownCategoryKey_returnsValidationErrorAndCreatesNoTag(): void
    {
        $author = null;
        $route  = null;

        try {
            // Arrange
            $author = $this->createUserWithUserRole();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $name   = sprintf('test-tag-%s', fake()->uuid());

            // Act
            $response = $this->actingAs($author)->post('/ajax/tag', [
                'context'       => $author->public_key,
                'context_class' => 'user',
                'category'      => 'not_a_tag_category',
                'model_id'      => $route->public_key,
                'name'          => $name,
            ]);

            // Assert
            $response->assertInvalid(['category']);
            $this->assertDatabaseMissing('tags', ['name' => $name]);
        } finally {
            $this->cleanUpTagsOfUsers([$author]);
            $this->cleanUp(route: $route, users: [$author]);
        }
    }

    #[Test]
    public function delete_givenTeamTagOnOwnRoute_deletesIt(): void
    {
        $author = null;
        $team   = null;
        $route  = null;
        $tag    = null;

        try {
            // Arrange - the author is not a team member, so only TagPolicy::edit()'s per-category
            // fallback to the route's own permissions allows this
            $author = User::factory()->create();
            $team   = $this->createTeam();
            $route  = DungeonRoute::factory()->create(['author_id' => $author->id]);
            $tag    = $this->createTeamTag($team, $route);

            // Act
            $response = $this->actingAs($author)->delete(sprintf('/ajax/tag/%d', $tag->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        } finally {
            $this->cleanUp(tag: $tag, route: $route, team: $team, users: [$author]);
        }
    }

    private function createUserWithUserRole(): User
    {
        $user = User::factory()->create(['public_key' => User::generateRandomPublicKey()]);
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * @param array<int, User|null> $users
     */
    private function cleanUpTagsOfUsers(array $users): void
    {
        foreach (array_filter($users) as $user) {
            Tag::where('context_class', User::class)->where('context_id', $user->id)->delete();
        }
    }

    private function cleanUpTagsOfTeam(?Team $team): void
    {
        if ($team !== null) {
            Tag::where('context_class', Team::class)->where('context_id', $team->id)->delete();
        }
    }

    private function createUserTagFor(User $user, ?DungeonRoute $dungeonRoute = null, ?string $name = null): Tag
    {
        return Tag::create([
            'context_id'      => $user->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $dungeonRoute?->id,
            'model_class'     => $dungeonRoute === null ? null : DungeonRoute::class,
            'name'            => $name ?? sprintf('test-tag-%s', fake()->uuid()),
            'color'           => null,
        ]);
    }

    private function createTeamTag(Team $team, DungeonRoute $dungeonRoute): Tag
    {
        return Tag::create([
            'context_id'      => $team->id,
            'context_class'   => Team::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM],
            'model_id'        => $dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => sprintf('test-team-tag-%s', fake()->uuid()),
            'color'           => null,
        ]);
    }

    private function createTeam(): Team
    {
        return Team::create([
            'public_key'   => fake()->unique()->uuid(),
            'name'         => sprintf('test-team-%s', fake()->uuid()),
            'description'  => 'Created by AjaxTagControllerTest',
            'invite_code'  => fake()->unique()->uuid(),
            'default_role' => TeamUserRole::Member,
        ]);
    }

    /**
     * @param array<int, User|null> $users
     */
    private function cleanUp(?Tag $tag = null, ?DungeonRoute $route = null, ?Team $team = null, array $users = []): void
    {
        if ($tag !== null) {
            Tag::where('id', $tag->id)->delete();
        }

        if ($route !== null) {
            DungeonRoute::where('id', $route->id)->delete();
        }

        if ($team !== null) {
            TeamUser::where('team_id', $team->id)->delete();
            Team::where('id', $team->id)->delete();
        }

        foreach (array_filter($users) as $user) {
            $user->delete();
        }
    }
}
