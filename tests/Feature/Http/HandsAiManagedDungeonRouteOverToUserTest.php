<?php

namespace Tests\Feature\Http;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * A user changing an AI-managed route on the website takes it over from the AI client that created it: the MCP server
 * cannot delete it, while its AI provenance is kept.
 */
#[Group('Mcp')]
#[Group('DungeonRoute')]
#[Group('HandsAiManagedDungeonRouteOverToUser')]
final class HandsAiManagedDungeonRouteOverToUserTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string AI_CLIENT_NAME = 'Claude Code';

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, DungeonRoute> */
    private array $createdDungeonRoutes = [];

    /** @var array<int, Team> */
    private array $createdTeams = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->defaultHeaders = [
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->createdDungeonRoutes as $dungeonRoute) {
            KillZone::query()->where('dungeon_route_id', $dungeonRoute->id)->get()->each(static fn(KillZone $killZone) => $killZone->delete());
            DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            DungeonRouteFavorite::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            DungeonRoute::find($dungeonRoute->id)?->delete();
        }
        $this->createdDungeonRoutes = [];

        foreach ($this->createdTeams as $team) {
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
        }
        $this->createdTeams = [];

        foreach ($this->createdUsers as $user) {
            $user->syncRoles([]);
            $user->delete();
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    #[Test]
    public function handle_givenOwnerSavesTheRouteSettings_handsTheRouteOverAndKeepsItsAiProvenance(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner);

        // Act
        $response = $this->actingAs($owner)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $dungeonRoute]), [
            'dungeon_route_title' => 'Renamed by its user',
        ]);

        // Assert
        $response->assertSuccessful();
        $dungeonRoute->refresh();
        $this->assertSame('Renamed by its user', $dungeonRoute->title);
        $this->assertFalse($dungeonRoute->isManagedByAi());
        $this->assertSame(DungeonRouteAiProvider::Anthropic, $dungeonRoute->ai_provider);
        $this->assertSame(self::AI_CLIENT_NAME, $dungeonRoute->ai_client_name);
    }

    #[Test]
    public function handle_givenOwnerAddsAPull_handsTheRouteOver(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner);

        // Act
        $response = $this->actingAs($owner)->post(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), [
            'color'   => '#ff0000',
            'index'   => 1,
            'enemies' => [],
            'spells'  => [],
        ]);

        // Assert
        $response->assertSuccessful();
        $this->assertSame(1, $dungeonRoute->killZones()->count());
        $this->assertFalse(self::freshModel($dungeonRoute)->isManagedByAi());
    }

    #[Test]
    public function handle_givenOwnerChangesThePublishedState_handsTheRouteOver(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner, PublishedState::TEAM);

        // Act
        $response = $this->actingAs($owner)->postJson(route('api.dungeonroute.publishedstate', ['dungeonRoute' => $dungeonRoute]), [
            'published_state' => PublishedState::UNPUBLISHED,
        ]);

        // Assert
        $response->assertNoContent();
        $dungeonRoute->refresh();
        $this->assertSame(PublishedState::ALL[PublishedState::UNPUBLISHED], $dungeonRoute->published_state_id);
        $this->assertFalse($dungeonRoute->isManagedByAi());
    }

    #[Test]
    public function handle_givenTeamCollaboratorAddsAPull_handsTheRouteOver(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $collaborator = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner, PublishedState::TEAM);
        $team         = $this->createTeamWith($collaborator, TeamUserRole::Collaborator);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update(['team_id' => $team->id]);

        // Act
        $response = $this->actingAs($collaborator)->post(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), [
            'color'   => '#ff0000',
            'index'   => 1,
            'enemies' => [],
            'spells'  => [],
        ]);

        // Assert
        $response->assertSuccessful();
        $this->assertSame(1, $dungeonRoute->killZones()->count());
        $this->assertFalse(self::freshModel($dungeonRoute)->isManagedByAi());
    }

    #[Test]
    public function handle_givenSomeoneElseTriesToAddAPull_returnsForbiddenAndKeepsTheRouteAiManaged(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $stranger     = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner);

        // Act
        $response = $this->actingAs($stranger)->post(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), [
            'color'   => '#ff0000',
            'index'   => 1,
            'enemies' => [],
            'spells'  => [],
        ]);

        // Assert
        $response->assertForbidden();
        $this->assertSame(0, $dungeonRoute->killZones()->count());
        $this->assertTrue(self::freshModel($dungeonRoute)->isManagedByAi());
    }

    #[Test]
    public function handle_givenOwnerSendsAnInvalidPublishedState_returnsValidationErrorAndKeepsTheRouteAiManaged(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner, PublishedState::TEAM);

        // Act
        $response = $this->actingAs($owner)->postJson(route('api.dungeonroute.publishedstate', ['dungeonRoute' => $dungeonRoute]), [
            'published_state' => 'not_a_published_state',
        ]);

        // Assert
        $response->assertJsonValidationErrors(['published_state']);
        $this->assertTrue(self::freshModel($dungeonRoute)->isManagedByAi());
    }

    #[Test]
    public function handle_givenOwnerFavoritesTheRoute_keepsTheRouteAiManaged(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createAiManagedDungeonRoute($owner);

        // Act
        $response = $this->actingAs($owner)->post(route('api.dungeonroute.favorite', ['dungeonRoute' => $dungeonRoute]));

        // Assert
        $response->assertSuccessful();
        $this->assertTrue(DungeonRouteFavorite::query()->where('dungeon_route_id', $dungeonRoute->id)->exists());
        $this->assertTrue(self::freshModel($dungeonRoute)->isManagedByAi());
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        $this->createdUsers[] = $user;

        return $user;
    }

    private function createAiManagedDungeonRoute(User $owner, string $publishedState = PublishedState::UNPUBLISHED): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, challengeMode: true, minEnemies: 1);

        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ]);
        $this->createdDungeonRoutes[] = $dungeonRoute;

        DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
            'ai_provider'    => DungeonRouteAiProvider::Anthropic->value,
            'ai_client_name' => self::AI_CLIENT_NAME,
            'ai_managed'     => true,
        ]);

        return $dungeonRoute->refresh();
    }

    private function createTeamWith(User $user, TeamUserRole $role): Team
    {
        $team = Team::create([
            'name'         => sprintf('AI hand-over test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by HandsAiManagedDungeonRouteOverToUserTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
        $this->createdTeams[] = $team;

        TeamUser::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role'    => $role,
        ]);

        return $team;
    }
}
