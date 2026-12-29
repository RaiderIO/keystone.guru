<?php

namespace Tests\Feature\App\Service\Team;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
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
use App\Repositories\Database\TeamRepository;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAssignedRouteContinuation;
use App\Service\Team\Dtos\TeamAssignedRouteContinuationResult;
use App\Service\Team\Exceptions\TeamAssignedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAssignedRouteGoneException;
use App\Service\Team\TeamAssignedRouteContinuationServiceInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
#[Group('TeamAssignedRoute')]
#[Group('full')]
final class TeamAssignedRouteContinuationServiceTest extends PublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private TeamAssignedRouteContinuationServiceInterface $service;

    private Team $team;

    private User $moderator;

    private Dungeon $dungeon;

    private Season $earlierSeason;

    private Season $season;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->service       = app(TeamAssignedRouteContinuationServiceInterface::class);
        $this->dungeon       = Dungeon::query()->where('active', true)->whereNotNull('challenge_mode_id')->orderBy('id')->firstOrFail();
        $this->earlierSeason = $this->createSeason(['start' => now()->subYears(2)], [$this->dungeon->id]);
        // Key levels 2 up to and including 25
        $this->season    = $this->createSeason(['start' => now()->subMinute()], [$this->dungeon->id]);
        $this->team      = $this->createTeam();
        $this->moderator = $this->createTeamUser($this->team, TeamUserRole::Moderator);

        $this->beforeApplicationDestroyed(function (): void {
            DungeonRoute::query()->where('team_id', $this->team->id)->get()->each->delete();
        });
    }

    #[Test]
    public function getContinuations_givenRoutesOfSeveralSeasons_returnsOnlyTheEarlierOne(): void
    {
        // Arrange
        $upcomingSeason = $this->createSeason(['start' => now()->addWeeks(4)]);
        $earlier        = $this->assign($this->createRoute());
        $others         = [
            $this->assign($this->createRoute(['season_id' => $this->season->id])),
            $this->assign($this->createRoute(['season_id' => $upcomingSeason->id])),
            $this->assign($this->createRoute(['season_id' => null])),
        ];

        // Act
        $continuations = $this->service->getContinuations($this->team, $this->moderator, $this->season, collect([$earlier, ...$others]));

        // Assert
        $this->assertSame([$earlier->id], $continuations->keys()->all());
        $this->assertNull($continuations->get($earlier->id)?->copy);
    }

    #[Test]
    public function getContinuations_givenTheNewestSeasonHasYetToStart_returnsNothing(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $before        = $this->continuation($assignedRoute);
        $this->createSeason(['start' => now()->addWeeks(4)], [$this->dungeon->id]);

        // Act
        $after = $this->continuation($assignedRoute);

        // Assert
        $this->assertNotNull($before);
        $this->assertNull($after);
    }

    /**
     * @param 'moderator'|'other' $author
     */
    #[Test]
    #[TestWith(['other', PublishedState::TEAM, true])]
    #[TestWith(['other', PublishedState::WORLD, true])]
    #[TestWith(['other', PublishedState::UNPUBLISHED, false])]
    #[TestWith(['moderator', PublishedState::UNPUBLISHED, true])]
    public function getContinuations_givenACopyInTheTeam_returnsItUnlessSomebodyElseHasToPublishIt(string $author, string $publishedState, bool $isOffered): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $copy          = $this->createCopy($assignedRoute, $author === 'moderator' ? $this->moderator : $this->createTeamUser($this->team, TeamUserRole::Collaborator), $publishedState);

        // Act
        $continuation = $this->continuation($assignedRoute);

        // Assert
        $this->assertNotNull($continuation);
        $this->assertSame([$isOffered ? $copy->id : null, !$isOffered], [$continuation->copy?->id, $continuation->isWaitingForAuthor]);
    }

    #[Test]
    public function continueInSeason_givenTheAuthorContinuedItOutsideTheTeam_returnsAssignmentOfACopyOfTheModerator(): void
    {
        // Arrange
        $author        = $this->createTeamUser($this->team, TeamUserRole::Member);
        $assignedRoute = $this->assign($this->createRoute(['author_id' => $author->id]));
        $privateCopy   = $this->createCopy($assignedRoute, $author, PublishedState::UNPUBLISHED);
        $privateCopy->update(['team_id' => null]);

        // Act
        $continuation = $this->continuation($assignedRoute);
        $exception    = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertSame([null, false], [$continuation?->copy, $continuation?->isWaitingForAuthor]);
        $this->assertNull($exception);
        $copy = $this->team->assignedRoutes()->firstOrFail()->dungeonRoute;
        $this->assertSame([$this->moderator->id, $this->season->id], [$copy->author_id, $copy->season_id]);
        $this->assertSame(
            [null, PublishedState::ALL[PublishedState::UNPUBLISHED]],
            [$privateCopy->refresh()->team_id, $privateCopy->published_state_id],
        );
        $this->assertNull(app(DungeonRouteSeasonContinuationServiceInterface::class)->getContinuationSeason($assignedRoute->dungeonRoute));
    }

    #[Test]
    public function getContinuations_givenACopyOutsideTheTeam_returnsNoCopy(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $author        = $this->createTeamUser($this->team, TeamUserRole::Collaborator);
        $this->createTeamDungeonRoute($this->createTeam(), $this->dungeon->id, [
            'author_id' => $author->id,
            'season_id' => $this->season->id,
            'clone_of'  => $assignedRoute->dungeonRoute->public_key,
        ]);

        // Act
        $continuation = $this->continuation($assignedRoute);

        // Assert
        $this->assertNotNull($continuation);
        $this->assertNull($continuation->copy);
    }

    #[Test]
    public function getContinuations_givenAnUpgradeDraftOfACopy_returnsTheCopyItself(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $draft         = $this->createCopy($assignedRoute, $this->moderator, PublishedState::UNPUBLISHED);
        $copy          = $this->createCopy($assignedRoute, $this->moderator, PublishedState::UNPUBLISHED);
        $draft->update(['upgrade_of_dungeon_route_id' => $copy->id]);

        // Act
        $continuation = $this->continuation($assignedRoute);

        // Assert
        $this->assertSame($copy->id, $continuation?->copy?->id);
    }

    #[Test]
    public function continueInSeason_givenNoCopy_returnsAssignmentOfANewOnePublishedToTheTeamOnly(): void
    {
        // Arrange
        $lineup        = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $original      = $this->createRoute(['published_state_id' => PublishedState::ALL[PublishedState::WORLD]]);
        $assignedRoute = $this->assign($original, 4, 30, $lineup);

        // Act
        $result = $this->continueInSeason($assignedRoute)->assignedRoute;

        // Assert
        $copy = DungeonRoute::findOrFail($result->dungeon_route_id);
        $this->assertSame([$result->id], $this->team->assignedRoutes()->pluck('id')->all());
        $this->assertSame([$lineup->id, 4, 25], [$result->team_lineup_id, $result->level_min, $result->level_max]);
        $this->assertSame(
            [$original->public_key, $this->moderator->id, $this->team->id, $this->season->id, PublishedState::ALL[PublishedState::TEAM]],
            [$copy->clone_of, $copy->author_id, $copy->team_id, $copy->season_id, $copy->published_state_id],
        );
        $this->assertSame(
            [$this->earlierSeason->id, PublishedState::ALL[PublishedState::WORLD]],
            [$original->refresh()->season_id, $original->published_state_id],
        );
    }

    #[Test]
    #[TestWith([PublishedState::UNPUBLISHED, PublishedState::TEAM])]
    #[TestWith([PublishedState::WORLD, PublishedState::WORLD])]
    public function continueInSeason_givenOwnCopy_returnsAssignmentOfThatCopy(string $publishedState, string $expected): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $copy          = $this->createCopy($assignedRoute, $this->moderator, $publishedState);

        // Act
        $result = $this->continueInSeason($assignedRoute)->assignedRoute;

        // Assert
        $this->assertSame($copy->id, $result->dungeon_route_id);
        $this->assertSame(PublishedState::ALL[$expected], $copy->refresh()->published_state_id);
        $this->assertSame(2, $this->team->dungeonRoutes()->count());
    }

    #[Test]
    public function continueInSeason_givenUnpublishedCopyOfSomebodyElse_throwsAndLeavesItAlone(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $copy          = $this->createCopy($assignedRoute, $this->createTeamUser($this->team, TeamUserRole::Collaborator), PublishedState::UNPUBLISHED);

        // Act
        $exception = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertInstanceOf(SeasonContinuationException::class, $exception);
        $this->assertSame(PublishedState::ALL[PublishedState::UNPUBLISHED], $copy->refresh()->published_state_id);
        $this->assertSame([$assignedRoute->id], $this->team->assignedRoutes()->pluck('id')->all());
    }

    #[Test]
    public function continueInSeason_givenCopyThatMissesARequiredEnemy_throwsAndKeepsTheUnpublishedCopy(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $this->createNextMappingVersion();

        // Act
        $exception = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertInstanceOf(TeamAssignedRouteContinuationIncompleteException::class, $exception);
        $this->assertSame([$assignedRoute->id], $this->team->assignedRoutes()->pluck('id')->all());
        $this->assertSame(
            PublishedState::ALL[PublishedState::UNPUBLISHED],
            $this->continuation($assignedRoute)?->copy?->published_state_id,
        );
    }

    #[Test]
    public function continueInSeason_givenSomebodyElseChangedTheAssignmentFirst_throwsAndLeavesNoCopy(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $assignedRoute->load('dungeonRoute');
        TeamAssignedRoute::query()->whereKey($assignedRoute->id)->delete();

        // Act
        $exception = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertInstanceOf(TeamAssignedRouteGoneException::class, $exception);
        $this->assertSame([$assignedRoute->dungeon_route_id], $this->team->dungeonRoutes()->pluck('id')->all());
    }

    /**
     * Two requests for the same route that both found no copy would each make one, and clean up what the other uses.
     */
    #[Test]
    public function continueInSeason_givenNoCopy_locksTheTeamBeforeMakingOne(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $copyCounts    = [];
        $this->interceptTeamLock(function () use (&$copyCounts): void {
            $copyCounts[] = $this->team->dungeonRoutes()->whereNotNull('clone_of')->count();
        });

        // Act
        $this->continueInSeason($assignedRoute);

        // Assert
        $this->assertSame(0, $copyCounts[0] ?? null);
        $this->assertSame(1, $this->team->dungeonRoutes()->whereNotNull('clone_of')->count());
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function continueInSeason_givenTheAssignmentChangedWhileWaitingForTheTeam_throwsWithoutMakingACopy(bool $isRemoved): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute(), 5, 9);
        $this->interceptTeamLock(static function () use ($assignedRoute, $isRemoved): void {
            $query = TeamAssignedRoute::query()->whereKey($assignedRoute->id);
            $isRemoved ? $query->delete() : $query->update(['level_max' => 7]);
        });
        $created = 0;
        DungeonRoute::created(static function () use (&$created): void {
            $created++;
        });

        // Act
        $exception = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertInstanceOf(TeamAssignedRouteGoneException::class, $exception);
        $this->assertSame(0, $created);
    }

    #[Test]
    public function continueInSeason_givenTheRouteIsAssignedForTwoRanges_returnsBothOnOneCopy(): void
    {
        // Arrange
        $dungeonRoute   = $this->createRoute();
        $assignedRoutes = [$this->assign($dungeonRoute, 2, 6), $this->assign($dungeonRoute, 7, 12)];

        // Act
        $results = array_map(fn(TeamAssignedRoute $assignedRoute): TeamAssignedRoute => $this->continueInSeason($assignedRoute)->assignedRoute, $assignedRoutes);

        // Assert
        $this->assertSame($results[0]->dungeon_route_id, $results[1]->dungeon_route_id);
        $this->assertSame([[2, 6], [7, 12]], array_map(static fn(TeamAssignedRoute $result): array => [$result->level_min, $result->level_max], $results));
        $this->assertSame(2, $this->team->dungeonRoutes()->count());
    }

    #[Test]
    public function continueInSeason_givenAnEnemyIsGoneFromTheLatestMapping_returnsWhatTheCopyDoesLess(): void
    {
        // Arrange
        $mappingVersion = $this->dungeon->getCurrentMappingVersionOrFail();
        $enemies        = Enemy::query()->where('mapping_version_id', $mappingVersion->id)->whereNotNull('npc_id')->whereNotNull('mdt_id')
            ->whereNull('mdt_npc_id')->orderBy('id')->limit(2)->get();
        $dungeonRoute = $this->createRoute(['enemy_forces' => $mappingVersion->enemy_forces_required]);
        $this->createPull($dungeonRoute, $enemies);
        $assignedRoute = $this->assign($dungeonRoute);
        $this->createNextMappingVersion(['npc_id' => $enemies->firstOrFail()->npc_id, 'mdt_id' => $enemies->firstOrFail()->mdt_id, 'required' => false]);

        // Act
        $loss = $this->continueInSeason($assignedRoute)->loss;

        // Assert
        $this->assertNotNull($loss);
        $this->assertSame([2, 1], [$loss->originalEnemyCount, $loss->enemyCount]);
        $this->assertSame([100, 0], [$loss->originalEnemyForcesPercentage, $loss->enemyForcesPercentage]);
        $this->assertSame($this->team->assignedRoutes()->pluck('dungeon_route_id')->all(), [$loss->copy->id]);
    }

    #[Test]
    #[TestWith([100, 100, false])]
    #[TestWith([100, 101, false])]
    #[TestWith([100, 99, true])]
    public function continueInSeason_givenOwnCopyWithOtherEnemyForces_returnsALossOnlyWhenTheyAreLower(int $original, int $copied, bool $isLoss): void
    {
        // Arrange
        $required      = $this->dungeon->getCurrentMappingVersionOrFail()->enemy_forces_required;
        $assignedRoute = $this->assign($this->createRoute(['enemy_forces' => (int)ceil($required * $original / 100)]));
        $this->createCopy($assignedRoute, $this->moderator, PublishedState::UNPUBLISHED)->update(['enemy_forces' => (int)ceil($required * $copied / 100)]);

        // Act
        $result = $this->continueInSeason($assignedRoute);

        // Assert
        $this->assertSame($isLoss ? [$original, $copied] : null, $result->loss === null ? null : [
            $result->loss->originalEnemyForcesPercentage,
            $result->loss->enemyForcesPercentage,
        ]);
    }

    #[Test]
    public function continueInSeason_givenAPublishedCopyThatDoesLess_returnsNoLoss(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute(['enemy_forces' => 1000]));
        $copy          = $this->createCopy($assignedRoute, $this->moderator, PublishedState::TEAM);
        $copy->update(['enemy_forces' => 0]);

        // Act
        $result = $this->continueInSeason($assignedRoute);

        // Assert
        $this->assertSame($copy->id, $result->assignedRoute->dungeon_route_id);
        $this->assertNull($result->loss);
    }

    #[Test]
    public function continueInSeason_givenADeadlockWhileCopying_returnsAssignmentOfTheCopyOfTheNextAttempt(): void
    {
        // Arrange
        $assignedRoute = $this->assign($this->createRoute());
        $deadlocks     = 0;
        // The copy joins the team
        DungeonRoute::updated(static function (DungeonRoute $dungeonRoute) use (&$deadlocks): void {
            if ($deadlocks === 0 && $dungeonRoute->clone_of !== null && $dungeonRoute->wasChanged('team_id')) {
                $deadlocks++;

                throw new QueryException('phpunit', 'insert', [], new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));
            }
        });

        // Act
        $exception = $this->catchThrowable(fn(): TeamAssignedRouteContinuationResult => $this->continueInSeason($assignedRoute));

        // Assert
        $this->assertSame(1, $deadlocks);
        $this->assertNull($exception);
        $copies = $this->team->dungeonRoutes()->whereNotNull('clone_of')->get();
        $this->assertSame([PublishedState::ALL[PublishedState::TEAM]], $copies->pluck('published_state_id')->all());
        $this->assertSame($copies->pluck('id')->all(), $this->team->assignedRoutes()->pluck('dungeon_route_id')->all());
        $this->assertSame(1, DungeonRoute::query()->where('clone_of', $assignedRoute->dungeonRoute->public_key)->count());
    }

    /**
     * @param \Closure(): void $before Runs every time the team is about to be locked
     */
    private function interceptTeamLock(\Closure $before): void
    {
        $teamRepository = $this->createPartialMockPublic(TeamRepository::class, ['lockForUpdate']);
        $teamRepository->expects($this->atLeastOnce())->method('lockForUpdate')->willReturnCallback(static function (Team $team) use ($before): void {
            $before();
            new TeamRepository()->lockForUpdate($team);
        });
        app()->instance(TeamRepositoryInterface::class, $teamRepository);
        $this->service = app(TeamAssignedRouteContinuationServiceInterface::class);
    }

    private function continuation(TeamAssignedRoute $assignedRoute): ?TeamAssignedRouteContinuation
    {
        return $this->service->getContinuations($this->team, $this->moderator, $this->season, collect([$assignedRoute]))->get($assignedRoute->id);
    }

    private function continueInSeason(TeamAssignedRoute $assignedRoute): TeamAssignedRouteContinuationResult
    {
        return $this->service->continueInSeason($this->team, $this->moderator, $this->season, $assignedRoute, GameServerRegion::getDefaultRegion());
    }

    /**
     * @param callable(): mixed $callback
     */
    private function catchThrowable(callable $callback): ?\Throwable
    {
        try {
            $callback();

            return null;
        } catch (\Throwable $throwable) {
            return $throwable;
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(array $attributes = []): DungeonRoute
    {
        return $this->createTeamDungeonRoute($this->team, $this->dungeon->id, array_merge([
            'season_id'          => $this->earlierSeason->id,
            'mapping_version_id' => $this->dungeon->getCurrentMappingVersionOrFail()->id,
            'teeming'            => false,
        ], $attributes));
    }

    private function createCopy(TeamAssignedRoute $assignedRoute, User $author, string $publishedState): DungeonRoute
    {
        return $this->createRoute([
            'author_id'          => $author->id,
            'season_id'          => $this->season->id,
            'clone_of'           => $assignedRoute->dungeonRoute->public_key,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ]);
    }

    /**
     * @param Collection<int, Enemy> $enemies
     */
    private function createPull(DungeonRoute $dungeonRoute, Collection $enemies): void
    {
        $killZone = KillZone::create(['dungeon_route_id' => $dungeonRoute->id, 'index' => 1, 'color' => '#ff0000']);
        foreach ($enemies as $enemy) {
            KillZoneEnemy::create(['kill_zone_id' => $killZone->id, 'npc_id' => $enemy->npc_id, 'mdt_id' => $enemy->mdt_id, 'enemy_id' => $enemy->id]);
        }
    }

    private function assign(DungeonRoute $dungeonRoute, int $min = 5, int $max = 9, ?TeamLineup $lineup = null): TeamAssignedRoute
    {
        return TeamAssignedRoute::factory()->forDungeonRoute($dungeonRoute)->create([
            'team_lineup_id' => $lineup?->id,
            'level_min'      => $min,
            'level_max'      => $max,
        ]);
    }

    /**
     * @param array<string, mixed> $enemyAttributes Of the only enemy in it, a required one by default
     */
    private function createNextMappingVersion(array $enemyAttributes = []): void
    {
        $current = $this->dungeon->getCurrentMappingVersionOrFail();
        // insertGetId() skips the created hook, which copies the dungeon's current mapping into the new version
        $mappingVersionId = MappingVersion::insertGetId([
            'game_version_id'                 => $current->game_version_id,
            'dungeon_id'                      => $current->dungeon_id,
            'version'                         => $current->version + 1,
            'enemy_forces_required'           => $current->enemy_forces_required,
            'enemy_forces_required_teeming'   => $current->enemy_forces_required_teeming,
            'enemy_forces_shrouded'           => $current->enemy_forces_shrouded,
            'enemy_forces_shrouded_zul_gamux' => $current->enemy_forces_shrouded_zul_gamux,
            'timer_max_seconds'               => $current->timer_max_seconds,
        ]);
        $this->beforeApplicationDestroyed(static function () use ($mappingVersionId): void {
            Enemy::query()->where('mapping_version_id', $mappingVersionId)->delete();
            MappingVersion::query()->whereKey($mappingVersionId)->toBase()->delete();
        });

        Enemy::create(array_merge([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => Floor::query()->where('dungeon_id', $this->dungeon->id)->firstOrFail()->id,
            'npc_id'             => null,
            'teeming'            => null,
            'required'           => true,
            'lat'                => 0,
            'lng'                => 0,
        ], $enemyAttributes));
    }
}
