<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\GameServerRegion;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\AjaxPublicTestCase;

#[Group('Controller')]
#[Group('Team')]
#[Group('TeamAssignedRoute')]
final class AjaxTeamAssignedRouteControllerTest extends AjaxPublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private const string GUEST = 'guest';

    private const string OUTSIDER = 'outsider';

    private const string SITE_ADMIN = 'site admin';

    private Team $team;

    private Season $season;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        self::assertNotNull($season);

        $this->season       = $season;
        $this->team         = $this->createTeam();
        $this->dungeonRoute = $this->createTeamDungeonRoute($this->team, $season->seasonDungeons()->firstOrFail()->dungeon_id, [
            'level_min' => $season->key_level_min + 1,
            'level_max' => $season->key_level_max - 1,
        ]);
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function store_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $this->actAs($actor);

        // Act
        $response = $this->postJson($this->url(), ['dungeon_route' => $this->dungeonRoute->public_key]);

        // Assert
        $response->assertStatus($allowed ? 201 : $deniedStatus);
        $this->assertSame($allowed ? 1 : 0, $this->team->assignedRoutes()->count());
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function update_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $assignedRoute = $this->assignedRoute();
        $this->actAs($actor);

        // Act
        $response = $this->putJson($this->url($assignedRoute), [
            'dungeon_route'  => $this->dungeonRoute->public_key,
            'team_lineup_id' => null,
            'level_min'      => $this->season->key_level_max,
            'level_max'      => $this->season->key_level_max,
        ]);

        // Assert
        $response->assertStatus($allowed ? 200 : $deniedStatus);
        $this->assertSame(
            [$allowed ? $this->season->key_level_max : $assignedRoute->level_min],
            $this->team->assignedRoutes()->pluck('level_min')->all(),
        );
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function continueInCurrentSeason_givenActorAndACopyInTheTeam_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $assignedRoute = $this->outdatedAssignedRoute();
        $copy          = $this->createTeamDungeonRoute($this->team, $this->dungeonRoute->dungeon_id, [
            'season_id' => $this->season->id,
            'clone_of'  => $this->dungeonRoute->public_key,
        ]);
        $this->actAs($actor);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertStatus($allowed ? 200 : $deniedStatus);
        $this->assertSame([$allowed ? $copy->id : $this->dungeonRoute->id], $this->team->assignedRoutes()->pluck('dungeon_route_id')->all());
    }

    #[Test]
    public function continueInCurrentSeason_givenRouteForTheCurrentSeason_returnsUnprocessable(): void
    {
        // Arrange
        $assignedRoute = $this->assignedRoute();
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertUnprocessable()->assertJsonValidationErrors(['assigned_route' => __('validation.custom.team_assigned_route.cannot_continue')]);
        $this->assertSame(1, $this->team->dungeonRoutes()->count());
    }

    #[Test]
    public function continueInCurrentSeason_givenOwnCopyWithoutEnemyForces_returnsTheLossWithALinkToIt(): void
    {
        // Arrange
        $mappingVersion = Dungeon::findOrFail($this->dungeonRoute->dungeon_id)->getCurrentMappingVersionOrFail();
        $this->dungeonRoute->update(['mapping_version_id' => $mappingVersion->id, 'enemy_forces' => $mappingVersion->enemy_forces_required]);
        $assignedRoute = $this->outdatedAssignedRoute();
        $moderator     = $this->createTeamUser($this->team, TeamUserRole::Moderator);
        $copy          = $this->createTeamDungeonRoute($this->team, $this->dungeonRoute->dungeon_id, [
            'author_id'          => $moderator->id,
            'season_id'          => $this->season->id,
            'clone_of'           => $this->dungeonRoute->public_key,
            'mapping_version_id' => $mappingVersion->id,
            'enemy_forces'       => 0,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        // Without these it cannot be published
        $requiredEnemies = Enemy::query()->where('mapping_version_id', $mappingVersion->id)->where('required', true)->get();
        $killZone        = KillZone::create(['dungeon_route_id' => $copy->id, 'index' => 1, 'color' => '#ff0000']);
        foreach ($requiredEnemies as $enemy) {
            KillZoneEnemy::create(['kill_zone_id' => $killZone->id, 'npc_id' => $enemy->npc_id, 'mdt_id' => $enemy->mdt_id, 'enemy_id' => $enemy->id]);
        }
        $this->actingAs($moderator);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertOk()->assertJsonPath('data.dungeon_route.public_key', $copy->public_key)->assertJsonPath('data.loss', [
            'original_enemy_count'             => 0,
            'enemy_count'                      => $requiredEnemies->count(),
            'original_enemy_forces_percentage' => 100,
            'enemy_forces_percentage'          => 0,
            'edit_url'                         => route('dungeonroute.edit', ['dungeon' => $copy->dungeon, 'dungeonroute' => $copy, 'title' => $copy->getTitleSlug()]),
        ]);
    }

    #[Test]
    public function continueInCurrentSeason_givenOwnCopyThatMissesARequiredEnemy_returnsUnprocessableWithALinkToIt(): void
    {
        // Arrange
        $assignedRoute    = $this->outdatedAssignedRoute();
        $moderator        = $this->createTeamUser($this->team, TeamUserRole::Moderator);
        $mappingVersionId = MappingVersion::query()
            ->where('dungeon_id', $this->dungeonRoute->dungeon_id)
            ->whereHas('enemies', static fn(Builder $query): Builder => $query->where('required', true)->whereNull('teeming'))
            ->firstOrFail()->id;
        $copy = $this->createTeamDungeonRoute($this->team, $this->dungeonRoute->dungeon_id, [
            'author_id'          => $moderator->id,
            'season_id'          => $this->season->id,
            'clone_of'           => $this->dungeonRoute->public_key,
            'mapping_version_id' => $mappingVersionId,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $this->actingAs($moderator);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertUnprocessable()->assertExactJson([
            'message'  => __('services.team.assigned_route.continuation_incomplete'),
            'edit_url' => route('dungeonroute.edit', ['dungeon' => $copy->dungeon, 'dungeonroute' => $copy, 'title' => $copy->getTitleSlug()]),
        ]);
        $this->assertSame([$assignedRoute->id], $this->team->assignedRoutes()->pluck('id')->all());
    }

    #[Test]
    public function continueInCurrentSeason_givenSomebodyElsesUnpublishedCopy_returnsUnprocessable(): void
    {
        // Arrange
        $assignedRoute = $this->outdatedAssignedRoute();
        $this->createTeamDungeonRoute($this->team, $this->dungeonRoute->dungeon_id, [
            'season_id'          => $this->season->id,
            'clone_of'           => $this->dungeonRoute->public_key,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertUnprocessable()->assertJsonValidationErrors(['assigned_route' => __('validation.custom.team_assigned_route.cannot_continue')]);
        $this->assertSame([$assignedRoute->id], $this->team->assignedRoutes()->pluck('id')->all());
    }

    #[Test]
    public function continueInCurrentSeason_givenNoRoutesLeftToCreate_returnsUnprocessable(): void
    {
        // Arrange
        $assignedRoute = $this->outdatedAssignedRoute();
        config(['keystoneguru.registered_user_dungeonroute_limit' => 0]);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($assignedRoute)));

        // Assert
        $response->assertUnprocessable()->assertJsonValidationErrors(['assigned_route' => __('controller.dungeonroute.continue_in_newer_season.limit_reached')]);
        $this->assertSame(1, $this->team->dungeonRoutes()->count());
    }

    #[Test]
    public function continueInCurrentSeason_givenAssignedRouteOfAnotherTeam_returnsNotFound(): void
    {
        // Arrange
        $otherRoute         = $this->createTeamDungeonRoute($this->createTeam(), $this->dungeonRoute->dungeon_id);
        $otherAssignedRoute = TeamAssignedRoute::factory()->forDungeonRoute($otherRoute)->create();
        $this->actAs(TeamUserRole::Admin->value);

        // Act
        $response = $this->postJson(sprintf('%s/continue', $this->url($otherAssignedRoute)));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function delete_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $assignedRoute = $this->assignedRoute();
        $this->actAs($actor);

        // Act
        $response = $this->deleteJson($this->url($assignedRoute));

        // Assert
        $response->assertStatus($allowed ? 204 : $deniedStatus);
        $this->assertSame($allowed ? 0 : 1, $this->team->assignedRoutes()->count());
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: int}>
     */
    public static function manageProvider(): array
    {
        return [
            'guest'        => [self::GUEST, false, 401],
            'not in team'  => [self::OUTSIDER, false, 403],
            'member'       => [TeamUserRole::Member->value, false, 403],
            'collaborator' => [TeamUserRole::Collaborator->value, false, 403],
            'moderator'    => [TeamUserRole::Moderator->value, true, 403],
            'admin'        => [TeamUserRole::Admin->value, true, 403],
            'site admin'   => [self::SITE_ADMIN, true, 403],
        ];
    }

    #[Test]
    #[DataProvider('lookupProvider')]
    public function lookup_givenActor_returnsExpectedStatus(string $actor, int $status): void
    {
        // Arrange
        $assignedRoute = $this->assignedRoute();
        $this->actAs($actor);

        // Act
        $response = $this->getJson($this->lookupUrl($assignedRoute->level_min));

        // Assert
        $response->assertStatus($status);
        $this->assertSame(
            $status === 200 ? $this->dungeonRoute->public_key : null,
            $response->json('data.dungeon_route.public_key'),
        );
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function lookupProvider(): array
    {
        return [
            'guest'        => [self::GUEST, 401],
            'not in team'  => [self::OUTSIDER, 403],
            'member'       => [TeamUserRole::Member->value, 200],
            'collaborator' => [TeamUserRole::Collaborator->value, 200],
            'moderator'    => [TeamUserRole::Moderator->value, 200],
            'admin'        => [TeamUserRole::Admin->value, 200],
            'site admin'   => [self::SITE_ADMIN, 200],
        ];
    }

    #[Test]
    public function lookup_givenLineupWithoutItsOwnRoute_returnsTheTeamsDefault(): void
    {
        // Arrange
        $lineup        = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $assignedRoute = $this->assignedRoute();
        $this->actAs(TeamUserRole::Member->value);

        // Act
        $response = $this->getJson($this->lookupUrl($assignedRoute->level_min, $lineup));
        $nothing  = $this->getJson($this->lookupUrl($assignedRoute->level_min - 1, $lineup));

        // Assert
        $response->assertOk()->assertJsonPath('data.id', $assignedRoute->id)->assertJsonPath('data.is_team_default', true);
        $nothing->assertOk()->assertExactJson(['data' => null]);
    }

    #[Test]
    public function lookup_givenDefaultPartlyTakenOverByTheLineup_returnsTheCoveredLevelsNextToTheAssignedOnes(): void
    {
        // Arrange
        $lineup        = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $assignedRoute = $this->assignedRoute();
        TeamAssignedRoute::factory()->forDungeonRoute($this->dungeonRoute)->create([
            'team_lineup_id' => $lineup->id,
            'level_min'      => $assignedRoute->level_min + 3,
            'level_max'      => $assignedRoute->level_min + 5,
        ]);
        $this->actAs(TeamUserRole::Member->value);

        // Act
        $response = $this->getJson($this->lookupUrl($assignedRoute->level_min + 1, $lineup));

        // Assert
        $response->assertOk()->assertJsonPath('data.id', $assignedRoute->id);
        $this->assertSame(
            [$assignedRoute->level_min, $assignedRoute->level_max, $assignedRoute->level_min, $assignedRoute->level_min + 2],
            [
                $response->json('data.level_min'),
                $response->json('data.level_max'),
                $response->json('data.covered_level_min'),
                $response->json('data.covered_level_max'),
            ],
        );
    }

    #[Test]
    #[TestWith(['team_lineup_id'])]
    #[TestWith(['level_min'])]
    #[TestWith(['level_max'])]
    public function update_givenAFieldLeftOut_returnsUnprocessable(string $field): void
    {
        // Arrange
        $lineup        = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $assignedRoute = $this->assignedRoute();
        $assignedRoute->update(['team_lineup_id' => $lineup->id]);
        $this->actAs(TeamUserRole::Moderator->value);
        $body = $this->updateBody();
        unset($body[$field]);

        // Act
        $response = $this->putJson($this->url($assignedRoute), $body);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame([$field], array_keys($response->json('errors')));
        $this->assertSame([$assignedRoute->id], $this->team->assignedRoutes()->where('team_lineup_id', $lineup->id)->pluck('id')->all());
    }

    #[Test]
    public function store_givenNoLevels_returnsTheLevelsOfTheRoute(): void
    {
        // Arrange
        $lineup = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson($this->url(), [
            'dungeon_route'  => $this->dungeonRoute->public_key,
            'team_lineup_id' => $lineup->id,
        ]);

        // Assert
        $response->assertCreated();
        $this->assertSame(
            [$lineup->id, false, $this->dungeonRoute->level_min, $this->dungeonRoute->level_max],
            [
                $response->json('data.team_lineup_id'),
                $response->json('data.is_team_default'),
                $response->json('data.level_min'),
                $response->json('data.level_max'),
            ],
        );
    }

    #[Test]
    #[DataProvider('changedByAnotherModeratorProvider')]
    public function update_givenWhatAnotherModeratorDidSinceTheDialogOpened_returnsConflictWhenItIsInTheWay(
        string $change,
        int    $status,
    ): void {
        // Arrange
        $min           = $this->season->key_level_min;
        $assignedRoute = TeamAssignedRoute::factory()->forDungeonRoute($this->dungeonRoute)->create(['level_min' => $min, 'level_max' => $min + 4]);
        $seen          = [['id' => $assignedRoute->id, 'level_min' => $min, 'level_max' => $min + 4]];
        $otherRoute    = $this->createTeamDungeonRoute($this->team, $this->dungeonRoute->dungeon_id);
        $lineup        = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        if ($change === 'shortened') {
            $assignedRoute->update(['level_max' => $min + 2]);
        } elseif ($change !== 'nothing') {
            TeamAssignedRoute::factory()->forDungeonRoute($otherRoute)->create([
                'team_lineup_id' => $change === 'other lineup' ? $lineup->id : null,
                'level_min'      => $change === 'other levels' ? $min + 9 : $min + 5,
                'level_max'      => $min + 9,
            ]);
        }
        $stored = $this->storedAssignedRoutes();
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->putJson($this->url($assignedRoute), array_merge($this->updateBody(), [
            'level_max'            => $min + 6,
            'seen_assigned_routes' => $seen,
        ]));

        // Assert
        $response->assertStatus($status);
        if ($status === 409) {
            $response->assertJsonPath('message', __('services.team.assigned_route.gone'));
            $this->assertSame($stored, $this->storedAssignedRoutes());
        } else {
            $this->assertNotSame($stored, $this->storedAssignedRoutes());
        }
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function changedByAnotherModeratorProvider(): array
    {
        return [
            'nothing'                             => ['nothing', 200],
            'another route for levels it covers'  => ['overlapping', 409],
            'another route for other levels'      => ['other levels', 200],
            'a route of another lineup'           => ['other lineup', 200],
            'the assigned route itself shortened' => ['shortened', 409],
        ];
    }

    #[Test]
    public function store_givenARouteThatWasNotThereWhenTheDialogOpened_returnsConflict(): void
    {
        // Arrange
        $this->assignedRoute();
        $stored = $this->storedAssignedRoutes();
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson($this->url(), ['dungeon_route' => $this->dungeonRoute->public_key, 'seen_assigned_routes' => '']);

        // Assert
        $response->assertConflict();
        $this->assertSame($stored, $this->storedAssignedRoutes());
    }

    #[Test]
    public function store_givenRouteOfAnotherTeam_returnsUnprocessable(): void
    {
        // Arrange
        $otherRoute = $this->createTeamDungeonRoute($this->createTeam(), $this->dungeonRoute->dungeon_id, [
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        // Act & Assert
        $this->assertStoreRefused('dungeon_route', ['dungeon_route' => $otherRoute->public_key]);
    }

    #[Test]
    public function store_givenUnpublishedRoute_returnsUnprocessable(): void
    {
        // Arrange
        $this->dungeonRoute->update(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);

        // Act & Assert
        $this->assertStoreRefused('dungeon_route');
    }

    #[Test]
    public function store_givenDungeonOutsideTheSeason_returnsUnprocessable(): void
    {
        // Arrange
        $dungeon = Dungeon::query()
            ->whereNotIn('id', $this->season->seasonDungeons()->pluck('dungeon_id'))
            ->firstOrFail();
        $otherRoute = $this->createTeamDungeonRoute($this->team, $dungeon->id);

        // Act & Assert
        $this->assertStoreRefused('dungeon_route', ['dungeon_route' => $otherRoute->public_key]);
    }

    #[Test]
    public function store_givenLineupOfAnotherTeam_returnsUnprocessable(): void
    {
        // Arrange
        $otherLineup = TeamLineup::factory()->create(['team_id' => $this->createTeam()->id]);

        // Act & Assert
        $this->assertStoreRefused('team_lineup_id', ['team_lineup_id' => $otherLineup->id]);
    }

    #[Test]
    public function store_givenLevelAboveTheSeason_returnsUnprocessable(): void
    {
        $this->assertStoreRefused('level_min', ['level_max' => $this->season->key_level_max + 1]);
    }

    #[Test]
    #[TestWith(['PUT'])]
    #[TestWith(['DELETE'])]
    public function change_givenAssignedRouteOfAnotherTeam_returnsNotFound(string $method): void
    {
        // Arrange
        $otherRoute         = $this->createTeamDungeonRoute($this->createTeam(), $this->dungeonRoute->dungeon_id);
        $otherAssignedRoute = TeamAssignedRoute::factory()->forDungeonRoute($otherRoute)->create();
        $this->actAs(TeamUserRole::Admin->value);

        // Act
        $response = $this->json($method, $this->url($otherAssignedRoute), $this->updateBody());

        // Assert
        $response->assertNotFound();
        $this->assertNotNull($otherAssignedRoute->fresh());
        $this->assertSame(0, $this->team->assignedRoutes()->count());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function assertStoreRefused(string $field, array $attributes = []): void
    {
        $this->actAs(TeamUserRole::Moderator->value);

        $response = $this->postJson($this->url(), array_merge(['dungeon_route' => $this->dungeonRoute->public_key], $attributes));

        $response->assertUnprocessable();
        $this->assertSame([$field], array_keys($response->json('errors')));
        $this->assertSame(0, $this->team->assignedRoutes()->count());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function storedAssignedRoutes(): array
    {
        return $this->team->assignedRoutes()->orderBy('id')->get(['id', 'level_min', 'level_max'])->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function updateBody(): array
    {
        return [
            'dungeon_route'  => $this->dungeonRoute->public_key,
            'team_lineup_id' => null,
            'level_min'      => $this->season->key_level_min,
            'level_max'      => $this->season->key_level_max,
        ];
    }

    private function assignedRoute(): TeamAssignedRoute
    {
        return TeamAssignedRoute::factory()->forDungeonRoute($this->dungeonRoute)->create([
            'level_min' => $this->season->key_level_min + 1,
            'level_max' => $this->season->key_level_max,
        ]);
    }

    private function outdatedAssignedRoute(): TeamAssignedRoute
    {
        $this->dungeonRoute->update(['season_id' => $this->createSeason([], [$this->dungeonRoute->dungeon_id])->id]);

        return $this->assignedRoute();
    }

    private function actAs(string $actor): void
    {
        if ($actor === self::GUEST) {
            Auth::logout();

            return;
        }

        $this->actingAs($actor === self::SITE_ADMIN
            ? User::findOrFail(1)
            : $this->createTeamUser($this->team, TeamUserRole::tryFrom($actor)));
    }

    private function url(?TeamAssignedRoute $assignedRoute = null): string
    {
        return sprintf('/ajax/team/%s/assignedroute%s', $this->team->getRouteKey(), $assignedRoute === null ? '' : sprintf('/%d', $assignedRoute->id));
    }

    private function lookupUrl(int $keyLevel, ?TeamLineup $lineup = null): string
    {
        return sprintf('%s?%s', $this->url(), http_build_query(array_filter([
            'dungeon_id'     => $this->dungeonRoute->dungeon_id,
            'key_level'      => $keyLevel,
            'team_lineup_id' => $lineup?->id,
        ])));
    }
}
