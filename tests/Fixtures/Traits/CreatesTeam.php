<?php

namespace Tests\Fixtures\Traits;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Tests\TestCase;

/**
 * A team of the test's own, with members and routes.
 *
 * Everything created here is deleted again when the test's application is torn down, a team together with its lineups and
 * assigned routes.
 *
 * @mixin TestCase
 */
trait CreatesTeam
{
    /** @var array<int, Team> */
    private array $createdTeams = [];

    /** @var array<int, User> */
    private array $createdTeamUsers = [];

    /** @var array<int, DungeonRoute> */
    private array $createdTeamDungeonRoutes = [];

    protected function createTeam(): Team
    {
        $this->registerTeamCleanUp();

        return $this->createdTeams[] = Team::create([
            'name'        => sprintf('Test team %s', uniqid()),
            'public_key'  => Team::generateRandomPublicKey(),
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
            'description' => 'Created by a test',
        ]);
    }

    /**
     * @param TeamUserRole|null $role Null for a user who is not in the team
     */
    protected function createTeamUser(Team $team, ?TeamUserRole $role): User
    {
        $this->registerTeamCleanUp();

        $user = $this->createdTeamUsers[] = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        if ($role !== null) {
            TeamUser::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => $role]);
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes Any `dungeon_routes` column. Defaults to a route of the seeded admin that is published to the team.
     */
    protected function createTeamDungeonRoute(Team $team, int $dungeonId, array $attributes = []): DungeonRoute
    {
        $this->registerTeamCleanUp();

        // The factory takes these from a random dungeon
        $season = app(SeasonServiceInterface::class)->getActiveSeasonForDungeon(Dungeon::findOrFail($dungeonId), GameServerRegion::getDefaultRegion());

        return $this->createdTeamDungeonRoutes[] = DungeonRoute::factory()->create(array_merge([
            'team_id'            => $team->id,
            'dungeon_id'         => $dungeonId,
            'season_id'          => $season?->id,
            'level_min'          => $season->key_level_min ?? config('keystoneguru.keystone.levels.default_min'),
            'level_max'          => $season->key_level_max ?? config('keystoneguru.keystone.levels.default_max'),
            'published_state_id' => PublishedState::ALL[PublishedState::TEAM],
            'expires_at'         => null,
        ], $attributes));
    }

    private function registerTeamCleanUp(): void
    {
        if ($this->createdTeams === [] && $this->createdTeamUsers === [] && $this->createdTeamDungeonRoutes === []) {
            $this->beforeApplicationDestroyed(function (): void {
                // Fetched again: the test may have deleted them already, or changed them behind these instances
                DungeonRoute::query()->whereKey(array_column($this->createdTeamDungeonRoutes, 'id'))->get()->each->delete();
                foreach ($this->createdTeams as $team) {
                    Team::query()->find($team->id)?->delete();
                }
                foreach ($this->createdTeamUsers as $user) {
                    User::query()->find($user->id)?->delete();
                }
            });
        }
    }
}
