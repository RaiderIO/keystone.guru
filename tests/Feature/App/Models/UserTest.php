<?php

namespace Tests\Feature\App\Models;

use App\Models\CombatLog\ChallengeModeRun;
use App\Models\Creator\CreatorFollow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteRating;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionEnemyState;
use App\Models\Patreon\PatreonUserLink;
use App\Models\PublishedState;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('User')]
final class UserTest extends PublicTestCase
{
    private const int UNKNOWN_ID = 999999999;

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

    #[Test]
    public function delete_givenRatingsOnRoutesOfOthers_deletesThemAndUpdatesTheRatingOfTheRoutes(): void
    {
        // Arrange - the first route keeps a rating by someone else, the second has none left
        $user         = User::factory()->create();
        $otherUser    = User::factory()->create();
        $routeRated   = DungeonRoute::factory()->create(['author_id' => $otherUser->id, 'rating' => 6, 'rating_count' => 2]);
        $routeUnrated = DungeonRoute::factory()->create(['author_id' => $otherUser->id, 'rating' => 2, 'rating_count' => 1]);
        $keptRating   = DungeonRouteRating::create(['dungeon_route_id' => $routeRated->id, 'user_id' => $otherUser->id, 'rating' => 10]);
        DungeonRouteRating::create(['dungeon_route_id' => $routeRated->id, 'user_id' => $user->id, 'rating' => 2]);
        DungeonRouteRating::create(['dungeon_route_id' => $routeUnrated->id, 'user_id' => $user->id, 'rating' => 2]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertSame(
                [$keptRating->id],
                DungeonRouteRating::query()->whereIn('dungeon_route_id', [$routeRated->id, $routeUnrated->id])->pluck('id')->all(),
            );
            $this->assertEqualsWithDelta(10.0, $routeRated->refresh()->rating, 0.001);
            $this->assertSame(1, $routeRated->rating_count);
            $this->assertEqualsWithDelta(0.0, $routeUnrated->refresh()->rating, 0.001);
            $this->assertSame(0, $routeUnrated->rating_count);
        } finally {
            DungeonRouteRating::query()->whereIn('dungeon_route_id', [$routeRated->id, $routeUnrated->id])->delete();
            $routeRated->delete();
            $routeUnrated->delete();
            User::query()->whereKey([$user->id, $otherUser->id])->delete();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('delete_givenARowOfTheUser_deletesOnlyThatRow_DataProvider')]
    public function delete_givenARowOfTheUser_deletesOnlyThatRow(string $table, string $userIdColumn, array $attributes): void
    {
        // Arrange
        $user      = User::factory()->create();
        $otherUser = User::factory()->create();
        $row       = [$userIdColumn => $user->id, ...$attributes];
        $otherRow  = [$userIdColumn => $otherUser->id, ...$attributes];
        if (Schema::getColumnType($table, 'id') === 'char') {
            $row['id']      = Str::random(80);
            $otherRow['id'] = Str::random(80);
        }

        try {
            DB::table($table)->insert([$row, $otherRow]);

            // Act
            $user->delete();

            // Assert
            $this->assertSame(
                [$otherUser->id],
                DB::table($table)->whereIn($userIdColumn, [$user->id, $otherUser->id])->pluck($userIdColumn)->all(),
            );
        } finally {
            DB::table($table)->whereIn($userIdColumn, [$user->id, $otherUser->id])->delete();
            User::query()->whereKey([$user->id, $otherUser->id])->delete();
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function delete_givenARowOfTheUser_deletesOnlyThatRow_DataProvider(): array
    {
        return [
            'favorite'              => ['dungeon_route_favorites', 'user_id', ['dungeon_route_id' => self::UNKNOWN_ID]],
            'social link'           => ['user_social_links', 'user_id', ['platform' => 'website', 'url' => 'https://example.com']],
            'pinned route'          => ['user_pinned_dungeon_routes', 'user_id', ['dungeon_route_id' => self::UNKNOWN_ID, 'order' => 1]],
            'pinned collection'     => ['user_pinned_dungeon_route_collections', 'user_id', ['dungeon_route_collection_id' => self::UNKNOWN_ID, 'order' => 1]],
            'weekly dungeon views'  => ['user_dungeon_view_weeks', 'user_id', ['week_start' => '2027-01-04', 'dungeon_id' => 1, 'views' => 1, 'routes_viewed' => 0]],
            'IP address'            => ['user_ip_addresses', 'user_id', ['ip_address' => '192.0.2.1', 'count' => 1]],
            'tag'                   => ['tags', 'context_id', ['context_class' => User::class, 'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL], 'name' => 'test-tag']],
            'notification'          => ['user_notifications', 'user_id', ['notification_message_id' => self::UNKNOWN_ID]],
            'global read marker'    => ['global_notification_reads', 'user_id', ['notification_message_id' => self::UNKNOWN_ID]],
            'live session'          => ['live_sessions', 'user_id', ['dungeon_route_id' => self::UNKNOWN_ID, 'public_key' => 'usertst']],
            'scheduled publish'     => ['dungeon_route_scheduled_publishes', 'user_id', ['dungeon_route_id' => self::UNKNOWN_ID, 'published_state' => PublishedState::WORLD, 'publish_at' => '2030-01-01 00:00:00']],
            'ad-free gift given'    => ['patreon_ad_free_giveaways', 'giver_user_id', ['receiver_user_id' => self::UNKNOWN_ID]],
            'ad-free gift received' => ['patreon_ad_free_giveaways', 'receiver_user_id', ['giver_user_id' => self::UNKNOWN_ID]],
            'API token'             => ['oauth_access_tokens', 'user_id', ['client_id' => 'user-test', 'revoked' => false]],
            'authorization code'    => ['oauth_auth_codes', 'user_id', ['client_id' => 'user-test', 'revoked' => false]],
        ];
    }

    #[Test]
    public function delete_givenALinkedBattleNetAccount_deletesOnlyThatAccountAndItsCharacters(): void
    {
        // Arrange
        $character      = UserCharacter::factory()->create();
        $otherCharacter = UserCharacter::factory()->create();
        $user           = $character->user;
        $otherUser      = $otherCharacter->user;
        $run            = UserCharacterBestRun::factory()->create(['user_character_id' => $character->id]);
        $otherRun       = UserCharacterBestRun::factory()->create(['user_character_id' => $otherCharacter->id]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertSame(
                [$otherCharacter->id],
                UserCharacter::query()->whereIn('user_id', [$user->id, $otherUser->id])->pluck('id')->all(),
            );
            $this->assertSame(
                [$otherCharacter->user_battle_net_account_id],
                UserBattleNetAccount::query()->whereIn('user_id', [$user->id, $otherUser->id])->pluck('id')->all(),
            );
            $this->assertModelMissing($run);
            $this->assertModelExists($otherRun);
        } finally {
            UserCharacterBestRun::query()->whereKey([$run->id, $otherRun->id])->delete();
            UserCharacter::query()->whereIn('user_id', [$user->id, $otherUser->id])->delete();
            UserBattleNetAccount::query()->whereIn('user_id', [$user->id, $otherUser->id])->delete();
            User::query()->whereKey([$user->id, $otherUser->id])->delete();
        }
    }

    #[Test]
    public function delete_givenACharacterOfAnotherUserOnTheAccount_leavesNoCharacterWithoutAnAccount(): void
    {
        // Arrange
        $account   = UserBattleNetAccount::factory()->create();
        $user      = $account->user;
        $otherUser = User::factory()->create();
        UserCharacter::factory()->forAccount($account)->create(['user_id' => $otherUser->id]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertSame(0, UserBattleNetAccount::query()->whereKey($account->id)->count());
            $this->assertSame(0, UserCharacter::query()->where('user_battle_net_account_id', $account->id)->count());
        } finally {
            UserCharacter::query()->where('user_battle_net_account_id', $account->id)->delete();
            UserBattleNetAccount::query()->whereKey($account->id)->delete();
            User::query()->whereKey([$user->id, $otherUser->id])->delete();
        }
    }

    #[Test]
    public function delete_givenALinkedBattleNetAccount_locksItBeforeDeletingCharacters(): void
    {
        // Arrange
        $account = UserBattleNetAccount::factory()->create();
        $user    = $account->user;
        UserCharacter::factory()->forAccount($account)->create();
        /** @var list<string> $queries */
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            if ($query->connection->transactionLevel() > 0 && preg_match('/`user_(battle_net_accounts|characters|character_best_runs)`/', $query->sql) === 1) {
                $queries[] = $query->sql;
            }
        });

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertNotSame([], $queries);
            $this->assertMatchesRegularExpression('/^select .* from `user_battle_net_accounts` .* for update$/', $queries[0]);
            $this->assertMatchesRegularExpression('/^select .* from `user_characters` .* for update$/', $queries[1]);
            $this->assertStringStartsWith('delete from `user_character_best_runs`', $queries[2]);
            $this->assertStringStartsWith('delete from `user_characters`', $queries[3]);
        } finally {
            UserCharacter::query()->where('user_battle_net_account_id', $account->id)->delete();
            UserBattleNetAccount::query()->whereKey($account->id)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenRowsTiedToOtherRows_deletesThoseToo(): void
    {
        // Arrange
        $user          = User::factory()->create();
        $liveSession   = LiveSession::factory()->create(['user_id' => $user->id, 'dungeon_route_id' => self::UNKNOWN_ID]);
        $enemyState    = LiveSessionEnemyState::factory()->create(['live_session_id' => $liveSession->id]);
        $accessTokenId = Str::random(80);
        DB::table('oauth_access_tokens')->insert(['id' => $accessTokenId, 'user_id' => $user->id, 'client_id' => 'user-test', 'revoked' => false]);
        DB::table('oauth_refresh_tokens')->insert(['id' => Str::random(80), 'access_token_id' => $accessTokenId, 'revoked' => false]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseMissing('live_session_enemy_states', ['id' => $enemyState->id]);
            $this->assertDatabaseMissing('oauth_refresh_tokens', ['access_token_id' => $accessTokenId]);
        } finally {
            LiveSessionEnemyState::query()->whereKey($enemyState->id)->delete();
            LiveSession::query()->whereKey($liveSession->id)->delete();
            DB::table('oauth_refresh_tokens')->where('access_token_id', $accessTokenId)->delete();
            DB::table('oauth_access_tokens')->where('id', $accessTokenId)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenAnAvatar_deletesTheFileFromDiskToo(): void
    {
        // Arrange
        Storage::fake('local');
        $user = User::factory()->create();
        $path = sprintf('test/%s.png', $user->public_key);
        Storage::disk('local')->put($path, 'avatar');
        $file = File::create(['model_id' => $user->id, 'model_class' => User::class, 'disk' => 'local', 'path' => $path]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseMissing('files', ['id' => $file->id]);
            Storage::disk('local')->assertMissing($path);
        } finally {
            File::query()->whereKey($file->id)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenTwoPatreonLinks_deletesBoth(): void
    {
        // Arrange
        $user  = User::factory()->create();
        $links = PatreonUserLink::factory()->count(2)->create(['user_id' => $user->id]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertSame(0, PatreonUserLink::query()->whereKey($links->modelKeys())->count());
        } finally {
            PatreonUserLink::query()->whereKey($links->modelKeys())->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenAPasswordResetRequest_deletesIt(): void
    {
        // Arrange
        $user = User::factory()->create();
        Password::createToken($user);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseMissing('password_resets', ['email' => $user->email]);
        } finally {
            DB::table('password_resets')->where('email', $user->email)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenSimulationOptions_keepsThemWithoutTheUser(): void
    {
        // Arrange
        $user      = User::factory()->create();
        $optionsId = DB::table('simulation_craft_raid_events_options')->insertGetId([
            'public_key'                     => 'usertst',
            'dungeon_route_id'               => self::UNKNOWN_ID,
            'user_id'                        => $user->id,
            'key_level'                      => 10,
            'affix'                          => '',
            'hp_percent'                     => 27,
            'simulate_bloodlust_per_pull'    => '',
            'ranged_pull_compensation_yards' => 0,
            'use_mounts'                     => false,
        ]);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseHas('simulation_craft_raid_events_options', ['id' => $optionsId, 'user_id' => null]);
        } finally {
            DB::table('simulation_craft_raid_events_options')->where('id', $optionsId)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenATeamAdmin_promotesTheHighestRankedMember(): void
    {
        // Arrange
        $user      = User::factory()->create();
        $member    = User::factory()->create();
        $moderator = User::factory()->create();
        $team      = $this->createTeamWith($user, TeamUserRole::Admin);
        $team->addMember($member, TeamUserRole::Member);
        $team->addMember($moderator, TeamUserRole::Moderator);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertEquals(
                [$member->id => TeamUserRole::Member, $moderator->id => TeamUserRole::Admin],
                TeamUser::query()->where('team_id', $team->id)->pluck('role', 'user_id')->all(),
            );
        } finally {
            $team->delete();
            User::query()->whereKey([$user->id, $member->id, $moderator->id])->delete();
        }
    }

    #[Test]
    public function delete_givenTheOnlyMemberOfATeam_deletesTheTeam(): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeamWith($user, TeamUserRole::Admin);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseMissing('teams', ['id' => $team->id]);
        } finally {
            Team::query()->whereKey($team->id)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    }

    #[Test]
    public function delete_givenTheNextTeamAdminCannotBeAppointed_keepsTheAccountAndItsTeamRole(): void
    {
        // Arrange
        $user   = User::factory()->create();
        $member = User::factory()->create();
        $team   = $this->createTeamWith($user, TeamUserRole::Admin);
        $team->addMember($member, TeamUserRole::Member);
        TeamUser::updating(static fn() => throw new RuntimeException('Appointing failed'));

        try {
            // Act & Assert
            $this->assertThrows(static fn() => $user->delete(), RuntimeException::class, 'Appointing failed');
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->assertSame(TeamUserRole::Admin, $team->getUserRole($user));
        } finally {
            TeamUser::flushEventListeners();
            TeamUser::query()->where('team_id', $team->id)->delete();
            Team::query()->whereKey($team->id)->delete();
            User::query()->whereKey([$user->id, $member->id])->delete();
        }
    }

    #[Test]
    public function delete_givenATeamModerator_leavesTheTeamAndItsAdmin(): void
    {
        // Arrange
        $user  = User::factory()->create();
        $admin = User::factory()->create();
        $team  = $this->createTeamWith($user, TeamUserRole::Moderator);
        $team->addMember($admin, TeamUserRole::Admin);

        try {
            // Act
            $user->delete();

            // Assert
            $this->assertDatabaseHas('teams', ['id' => $team->id]);
            $this->assertEquals(
                [$admin->id => TeamUserRole::Admin],
                TeamUser::query()->where('team_id', $team->id)->pluck('role', 'user_id')->all(),
            );
        } finally {
            $team->delete();
            User::query()->whereKey([$user->id, $admin->id])->delete();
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
        ]);

        $team->addMember($user, $role);

        return $team;
    }
}
