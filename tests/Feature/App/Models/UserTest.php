<?php

namespace Tests\Feature\App\Models;

use App\Models\CombatLog\ChallengeModeRun;
use App\Models\Creator\CreatorFollow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('User')]
final class UserTest extends PublicTestCase
{
    #[Test]
    public function getTeamsUserCanAddRoutesTo_givenTeamsOfDifferentRoles_returnsTheCollaboratorAndHigherTeams(): void
    {
        // Arrange
        $user             = User::factory()->create();
        $memberTeam       = $this->createTeamWith($user, TeamUserRole::Member);
        $collaboratorTeam = $this->createTeamWith($user, TeamUserRole::Collaborator);
        $moderatorTeam    = $this->createTeamWith($user, TeamUserRole::Moderator);

        try {
            // Act
            $teams = $user->getTeamsUserCanAddRoutesTo();

            // Assert
            $this->assertEqualsCanonicalizing([$collaboratorTeam->id, $moderatorTeam->id], $teams->pluck('id')->all());
        } finally {
            $memberTeam->delete();
            $collaboratorTeam->delete();
            $moderatorTeam->delete();
            $user->delete();
        }
    }

    #[Test]
    public function getTeamsUserCanAddRoutesTo_givenASiteAdminWhoIsAPlainMember_excludesThatTeam(): void
    {
        // Arrange - the collaborator team is the positive control on the same user
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_ADMIN);
        $memberTeam       = $this->createTeamWith($user, TeamUserRole::Member);
        $collaboratorTeam = $this->createTeamWith($user, TeamUserRole::Collaborator);

        try {
            // Act
            $teams = $user->getTeamsUserCanAddRoutesTo();

            // Assert
            $this->assertSame([$collaboratorTeam->id], $teams->pluck('id')->all());
        } finally {
            $collaboratorTeam->delete();
            $memberTeam->delete();
            $user->delete();
        }
    }

    #[Test]
    public function delete_givenUserWithPopulatedDungeonRoute_firesTheDungeonRouteDeletingHook(): void
    {
        // Arrange - a route carrying the relations DungeonRoute::deleting is responsible for. A mass
        // delete on the relation skips that hook entirely and leaves every one of these behind (#3869).
        $user         = User::factory()->create();
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $user->id]);

        $file = File::create([
            'model_id'    => $dungeonRoute->id,
            'model_class' => DungeonRoute::class,
            'disk'        => 'local',
            'path'        => sprintf('test/%s.png', $dungeonRoute->public_key),
        ]);

        $thumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $dungeonRoute->dungeon->floors->firstOrFail()->id,
            'file_id'          => $file->id,
            'custom'           => false,
            'variant'          => DungeonRouteThumbnailVariant::Standard,
        ]);

        $tag = Tag::create([
            'context_id'      => $user->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => 'test-tag',
        ]);

        // Lives on the combatlog connection - the hook switches connection specifically to delete it
        $challengeModeRun = ChallengeModeRun::create([
            'dungeon_id'       => $dungeonRoute->dungeon_id,
            'dungeon_route_id' => $dungeonRoute->id,
            'level'            => 10,
            'success'          => true,
            'total_time_ms'    => 1000,
            'duplicate'        => false,
        ]);

        try {
            // Act
            $user->delete();

            // Assert - the route is gone, and so is everything hanging off it
            $this->assertDatabaseMissing('dungeon_routes', ['id' => $dungeonRoute->id]);
            $this->assertDatabaseMissing('dungeon_route_thumbnails', ['id' => $thumbnail->id]);
            $this->assertDatabaseMissing('files', ['id' => $file->id]);
            $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
            $this->assertDatabaseMissing(
                'challenge_mode_runs',
                ['id' => $challengeModeRun->id],
                'combatlog',
            );
        } finally {
            ChallengeModeRun::query()->where('id', $challengeModeRun->id)->delete();
            Tag::query()->where('id', $tag->id)->delete();
            DungeonRouteThumbnail::query()->where('id', $thumbnail->id)->delete();
            File::query()->where('id', $file->id)->delete();
            DungeonRoute::query()->where('id', $dungeonRoute->id)->delete();
            User::query()->where('id', $user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenUserFollowingAndFollowedByCreators_deletesOnlyTheirFollows(): void
    {
        // Arrange
        $user            = User::factory()->create();
        $creator         = User::factory()->create();
        $follower        = User::factory()->create();
        $followedCreator = CreatorFollow::factory()->forFollower($user)->forCreator($creator)->create();
        $followedUser    = CreatorFollow::factory()->forFollower($follower)->forCreator($user)->create();
        $unrelated       = CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseMissing('creator_follows', ['id' => $followedCreator->id]);
            $this->assertDatabaseMissing('creator_follows', ['id' => $followedUser->id]);
            $this->assertDatabaseHas('creator_follows', ['id' => $unrelated->id]);
        } finally {
            CreatorFollow::query()->whereKey([$followedCreator->id, $followedUser->id, $unrelated->id])->delete();
            User::query()->whereKey([$user->id, $creator->id, $follower->id])->delete();
        }
    }

    private function createTeamWith(User $user, TeamUserRole $role): Team
    {
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('User test %s', uniqid()),
            'description'  => 'Created by UserTest',
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);

        $team->addMember($user, $role);

        return $team;
    }
}
