<?php

namespace Tests\Feature\App\Service\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Enums\TeamAgreedRouteRefusal;
use App\Service\Team\Exceptions\TeamAgreedRouteGoneException;
use App\Service\Team\Exceptions\TeamAgreedRouteRefusedException;
use App\Service\Team\TeamAgreedRouteServiceInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
#[Group('TeamAgreedRoute')]
final class TeamAgreedRouteServiceTest extends PublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private const string OLD = 'old';

    private const string NEW = 'new';

    private TeamAgreedRouteServiceInterface $service;

    private Team $team;

    private Season $season;

    private int $dungeonId;

    private int $otherDungeonId;

    private int $dungeonIdOutsideSeason;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TeamAgreedRouteServiceInterface::class);

        [$this->dungeonId, $this->otherDungeonId, $this->dungeonIdOutsideSeason] = Dungeon::query()
            ->where('active', true)
            ->whereNotNull('challenge_mode_id')
            ->orderBy('id')
            ->limit(3)
            ->pluck('id')
            ->all();

        // Key levels 2 up to and including 25
        $this->season = $this->createSeason([], [$this->dungeonId, $this->otherDungeonId]);
        $this->team   = $this->createTeam();
    }

    /**
     * @param list<array{0: int, 1: int, 2: string}> $expected
     */
    #[Test]
    #[DataProvider('overlapProvider')]
    public function agree_givenAnAgreedRouteForLevels5To15_returnsRangesThatDoNotOverlap(int $min, int $max, array $expected): void
    {
        // Arrange
        $oldRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $newRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($oldRoute, 5, 15);

        // Act
        $agreedRoute = $this->agree($newRoute, $min, $max);

        // Assert
        $this->assertSame([$min, $max], [$agreedRoute->level_min, $agreedRoute->level_max]);
        $this->assertSame($expected, $this->storedRanges([self::OLD => $oldRoute, self::NEW => $newRoute]));
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: list<array{0: int, 1: int, 2: string}>}>
     */
    public static function overlapProvider(): array
    {
        return [
            'inside'     => [8, 10, [[5, 7, self::OLD], [8, 10, self::NEW], [11, 15, self::OLD]]],
            'around'     => [3, 18, [[3, 18, self::NEW]]],
            'exact'      => [5, 15, [[5, 15, self::NEW]]],
            'left'       => [2, 5, [[2, 5, self::NEW], [6, 15, self::OLD]]],
            'right'      => [15, 20, [[5, 14, self::OLD], [15, 20, self::NEW]]],
            'no overlap' => [16, 20, [[5, 15, self::OLD], [16, 20, self::NEW]]],
        ];
    }

    #[Test]
    public function agree_givenSeveralOverlappedRanges_returnsAllOfThemCut(): void
    {
        // Arrange
        $oldRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $newRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($oldRoute, 2, 6);
        $this->agree($oldRoute, 7, 9);
        $this->agree($oldRoute, 10, 20);

        // Act
        $this->agree($newRoute, 5, 12);

        // Assert
        $this->assertSame(
            [[2, 4, self::OLD], [5, 12, self::NEW], [13, 20, self::OLD]],
            $this->storedRanges([self::OLD => $oldRoute, self::NEW => $newRoute]),
        );
    }

    #[Test]
    public function agree_givenTheSameLevelsForAnotherLineupDungeonOrTeam_returnsThoseUntouched(): void
    {
        // Arrange
        $lineup            = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $otherLineup       = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $otherTeam         = $this->createTeam();
        $route             = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $otherDungeonRoute = $this->createTeamDungeonRoute($this->team, $this->otherDungeonId);
        $otherTeamRoute    = $this->createTeamDungeonRoute($otherTeam, $this->dungeonId);

        $untouched = [
            $this->agree($route, 2, 20)->id,
            $this->agree($route, 2, 20, $otherLineup)->id,
            $this->agree($otherDungeonRoute, 2, 20, $lineup)->id,
            $this->service->agree($otherTeam, $otherTeamRoute, $this->season, null, new KeyLevelRange(2, 20))->id,
        ];

        // Act
        $agreedRoute = $this->agree($route, 2, 20, $lineup);

        // Assert
        $this->assertSame($lineup->id, $agreedRoute->team_lineup_id);
        $this->assertEqualsCanonicalizing(
            [...$untouched, $agreedRoute->id],
            TeamAgreedRoute::query()
                ->whereIn('team_id', [$this->team->id, $otherTeam->id])
                ->where('level_min', 2)
                ->where('level_max', 20)
                ->pluck('id')
                ->all(),
        );
    }

    #[Test]
    public function agree_givenAnAgreedRouteToReplace_returnsItGoneOutsideTheNewLevelsToo(): void
    {
        // Arrange
        $route    = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $replaced = $this->agree($route, 5, 15);

        // Act
        $this->service->agree($this->team, $route, $this->season, null, new KeyLevelRange(8, 10), $replaced);

        // Assert
        $this->assertSame([[8, 10, self::OLD]], $this->storedRanges([self::OLD => $route]));
    }

    #[Test]
    public function agree_givenAnAgreedRouteToReplaceThatSomebodyElseChangedFirst_throwsGoneAndKeepsTheirs(): void
    {
        // Arrange
        $route    = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $replaced = $this->agree($route, 5, 15);
        $this->service->agree($this->team, $route, $this->season, null, new KeyLevelRange(8, 10), $replaced);

        // Act
        $response = $this->replaceExpectingGone($route, $replaced);

        // Assert
        $this->assertSame(409, $response);
        $this->assertSame([[8, 10, self::OLD]], $this->storedRanges([self::OLD => $route]));
    }

    #[Test]
    public function agree_givenAnAgreedRouteOfAnotherTeamToReplace_throwsGoneAndKeepsTheirs(): void
    {
        // Arrange
        $route          = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $otherTeam      = $this->createTeam();
        $otherTeamRoute = $this->createTeamDungeonRoute($otherTeam, $this->dungeonId);
        $otherAgreed    = $this->service->agree($otherTeam, $otherTeamRoute, $this->season, null, new KeyLevelRange(2, 20));

        // Act
        $response = $this->replaceExpectingGone($route, $otherAgreed);

        // Assert
        $this->assertSame(409, $response);
        $this->assertNotNull($otherAgreed->fresh());
        $this->assertSame(0, $this->team->agreedRoutes()->count());
    }

    #[Test]
    public function agree_givenNothingAgreedOnYet_returnsTheTeamRowLockedBeforeTheRangesAreRead(): void
    {
        // Arrange
        $route = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        DB::enableQueryLog();

        // Act
        $this->agree($route, 2, 20);

        // Assert
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $teamLockIndex  = $this->findQueryIndex($queries, '/^select .* from `teams` .* for update$/');
        $routeLockIndex = $this->findQueryIndex($queries, '/^select .* from `dungeon_routes` .* for update$/');
        $rangesIndex    = $this->findQueryIndex($queries, '/^select .* from `team_agreed_routes` /');

        $this->assertSame(0, $teamLockIndex, 'Without the lock two moderators agreeing at once deadlock');
        $this->assertLessThan($rangesIndex, $routeLockIndex, 'Without the lock a route leaving the team right now stays agreed on');
    }

    #[Test]
    public function agree_givenRouteOfAnotherTeam_throwsRefusal(): void
    {
        $this->assertRefused(
            TeamAgreedRouteRefusal::RouteNotInTeam,
            $this->createTeamDungeonRoute($this->createTeam(), $this->dungeonId),
        );
    }

    #[Test]
    public function agree_givenRouteThatLeftTheTeamInTheMeantime_throwsRefusal(): void
    {
        // Arrange
        $dungeonRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update(['team_id' => null]);

        // Act & Assert
        $this->assertRefused(TeamAgreedRouteRefusal::RouteNotInTeam, $dungeonRoute);
    }

    #[Test]
    public function agree_givenUnpublishedRoute_throwsRefusal(): void
    {
        $this->assertRefused(
            TeamAgreedRouteRefusal::RouteNotOpenToTeam,
            $this->createTeamDungeonRoute($this->team, $this->dungeonId, [
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]),
        );
    }

    #[Test]
    public function agree_givenDungeonOutsideTheSeason_throwsRefusal(): void
    {
        $this->assertRefused(
            TeamAgreedRouteRefusal::DungeonNotInSeason,
            $this->createTeamDungeonRoute($this->team, $this->dungeonIdOutsideSeason),
        );
    }

    #[Test]
    public function agree_givenLineupOfAnotherTeam_throwsRefusal(): void
    {
        $this->assertRefused(
            TeamAgreedRouteRefusal::LineupNotInTeam,
            $this->createTeamDungeonRoute($this->team, $this->dungeonId),
            TeamLineup::factory()->create(['team_id' => $this->createTeam()->id]),
        );
    }

    #[Test]
    #[TestWith([1, 10])]
    #[TestWith([10, 26])]
    #[TestWith([11, 10])]
    public function agree_givenLevelsOutsideTheSeason_throwsRefusal(int $min, int $max): void
    {
        $this->assertRefused(
            TeamAgreedRouteRefusal::LevelsNotInSeason,
            $this->createTeamDungeonRoute($this->team, $this->dungeonId),
            levels: new KeyLevelRange($min, $max),
        );
    }

    #[Test]
    #[TestWith([5, 15, 5, 15])]
    #[TestWith([1, 30, 2, 25])]
    #[TestWith([null, null, 2, 25])]
    public function getDefaultLevels_givenRouteLevels_returnsThemCutToTheSeason(?int $routeMin, ?int $routeMax, int $min, int $max): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->make(['level_min' => $routeMin, 'level_max' => $routeMax]);

        // Act
        $levels = $this->service->getDefaultLevels($dungeonRoute, $this->season);

        // Assert
        $this->assertSame([$min, $max], [$levels->min, $levels->max]);
    }

    #[Test]
    public function find_givenLineupWithAndWithoutItsOwnRoute_returnsItsOwnElseTheDefaultElseNull(): void
    {
        // Arrange
        $lineup       = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $defaultRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $lineupRoute  = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($defaultRoute, 5, 15);
        $this->agree($lineupRoute, 12, 20, $lineup);

        // Act & Assert
        $this->assertFound($lineupRoute, false, $this->service->find($this->team, $lineup, $this->dungeonId, 12));
        $this->assertFound($defaultRoute, true, $this->service->find($this->team, $lineup, $this->dungeonId, 11));
        $this->assertNull($this->service->find($this->team, $lineup, $this->dungeonId, 4));
        $this->assertNull($this->service->find($this->team, $lineup, $this->otherDungeonId, 12));
    }

    #[Test]
    public function find_givenNoLineup_returnsTheDefaultOnly(): void
    {
        // Arrange
        $lineup       = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $defaultRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($defaultRoute, 5, 15);
        $this->agree($this->createTeamDungeonRoute($this->team, $this->dungeonId), 12, 20, $lineup);

        // Act & Assert
        $this->assertFound($defaultRoute, true, $this->service->find($this->team, null, $this->dungeonId, 12));
        $this->assertNull($this->service->find($this->team, null, $this->dungeonId, 16));
    }

    #[Test]
    #[TestWith([PublishedState::TEAM])]
    #[TestWith([PublishedState::WORLD_WITH_LINK])]
    #[TestWith([PublishedState::WORLD])]
    public function find_givenRouteThatIsUnpublishedForAWhile_returnsTheDefaultUntilItIsPublishedAgain(string $publishedState): void
    {
        // Arrange
        $lineup       = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $defaultRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $lineupRoute  = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($defaultRoute, 2, 20);
        $this->agree($lineupRoute, 2, 20, $lineup);

        // Act
        $lineupRoute->update(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $whileUnpublished = $this->service->find($this->team, $lineup, $this->dungeonId, 10);

        $lineupRoute->update(['published_state_id' => PublishedState::ALL[$publishedState]]);
        $afterwards = $this->service->find($this->team, $lineup, $this->dungeonId, 10);

        // Assert
        $this->assertFound($defaultRoute, true, $whileUnpublished);
        $this->assertFound($lineupRoute, false, $afterwards);
    }

    #[Test]
    #[TestWith(['team_id'])]
    #[TestWith(['dungeon_id'])]
    public function find_givenARowThatNoLongerMatchesItsRoute_returnsNull(string $column): void
    {
        // Arrange
        $dungeonRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($dungeonRoute, 2, 20);
        $this->assertNotNull($this->service->find($this->team, null, $this->dungeonId, 10));

        // Past the model events that would delete the row
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
            $column => ['team_id' => $this->createTeam()->id, 'dungeon_id' => $this->otherDungeonId][$column],
        ]);

        // Act & Assert
        $this->assertNull($this->service->find($this->team, null, $this->dungeonId, 10));
    }

    #[Test]
    public function getCoverage_givenLineup_returnsTheDefaultOnlyWhereTheLineupHasNoRoute(): void
    {
        // Arrange
        $lineup       = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $defaultRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $lineupRoute  = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $this->agree($defaultRoute, 2, 20);
        $this->agree($lineupRoute, 5, 7, $lineup);
        $this->agree($lineupRoute, 10, 12, $lineup);

        // Act
        $coverage = $this->service->getCoverage($this->team, $lineup, [$this->dungeonId, $this->otherDungeonId]);

        // Assert
        $this->assertSame([$this->dungeonId, $this->otherDungeonId], $coverage->keys()->all());
        $this->assertSame([
            [2, 4, true],
            [5, 7, false],
            [8, 9, true],
            [10, 12, false],
            [13, 20, true],
        ], $coverage->get($this->dungeonId)?->map(static fn(TeamAgreedRouteCoverage $range): array => [
            $range->levels->min,
            $range->levels->max,
            $range->isTeamDefault(),
        ])->all());
        $this->assertSame([], $coverage->get($this->otherDungeonId)?->all());
    }

    #[Test]
    public function getCoverage_givenSeveralDungeons_returnsThemWithRoutesAndSeasonsInFourQueries(): void
    {
        // Arrange
        $this->agree($this->createTeamDungeonRoute($this->team, $this->dungeonId), 2, 20);
        $this->agree($this->createTeamDungeonRoute($this->team, $this->otherDungeonId), 2, 20);
        DB::enableQueryLog();

        // Act
        $titles = $this->service->getCoverage($this->team, null, [$this->dungeonId, $this->otherDungeonId])
            ->flatten()
            ->map(static fn(TeamAgreedRouteCoverage $coverage): string => sprintf(
                '%s %s',
                $coverage->agreedRoute->dungeonRoute->title,
                $coverage->agreedRoute->dungeonRoute->season?->expansion->name,
            ));

        // Assert
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(2, $titles);
        $this->assertCount(4, $queries);
    }

    #[Test]
    public function remove_givenAgreedRoute_returnsOnlyThatOneGone(): void
    {
        // Arrange
        $dungeonRoute = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $removed      = $this->agree($dungeonRoute, 2, 10);
        $kept         = $this->agree($dungeonRoute, 11, 20);

        // Act
        $this->service->remove($removed);

        // Assert
        $this->assertSame([$kept->id], $this->team->agreedRoutes()->pluck('id')->all());
    }

    #[Test]
    public function copyToLineup_givenAgreedRoutes_returnsCopiesOfTheLineupsOwnThatChangeByThemselves(): void
    {
        // Arrange
        $source = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $target = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $other  = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $route  = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $second = $this->createTeamDungeonRoute($this->team, $this->otherDungeonId);
        $this->agree($route, 2, 10, $source);
        $this->agree($second, 5, 8, $source);
        $this->agree($route, 11, 20);
        $this->agree($route, 3, 4, $other);

        // Act
        $counts = $this->service->getCopyableCounts($this->team, $this->season);
        $result = $this->service->copyToLineup($this->team, $source, $target, $this->season);
        $copies = $this->rangesOf($target);
        $this->agree($second, 2, 25, $target);

        // Assert
        $this->assertEquals([$source->id => 2, $other->id => 1], $counts->all());
        $this->assertSame([2, 0], [$result->copiedCount, $result->leftOutCount]);
        $this->assertSame([[$route->id, 2, 10], [$second->id, 5, 8]], $copies);
        $this->assertSame([[$route->id, 2, 10], [$second->id, 5, 8]], $this->rangesOf($source));
    }

    #[Test]
    public function copyToLineup_givenRoutesTheTeamCannotAgreeOnAnyMore_returnsThemLeftOut(): void
    {
        // Arrange
        $source  = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $target  = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $partly  = $this->createTeamDungeonRoute($this->team, $this->dungeonId);
        $hidden  = $this->createTeamDungeonRoute($this->team, $this->dungeonId, ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $outside = $this->createTeamDungeonRoute($this->team, $this->dungeonIdOutsideSeason);
        foreach ([[$partly, 20, 30], [$partly, 26, 28], [$hidden, 2, 5], [$outside, 2, 5]] as [$dungeonRoute, $min, $max]) {
            TeamAgreedRoute::factory()->forDungeonRoute($dungeonRoute)->create(['team_lineup_id' => $source->id, 'level_min' => $min, 'level_max' => $max]);
        }

        // Act
        $counts = $this->service->getCopyableCounts($this->team, $this->season);
        $result = $this->service->copyToLineup($this->team, $source, $target, $this->season);

        // Assert
        $this->assertSame([$source->id => 1], $counts->all());
        $this->assertSame([1, 3], [$result->copiedCount, $result->leftOutCount]);
        $this->assertSame([[$partly->id, 20, 25]], $this->rangesOf($target));
    }

    #[Test]
    public function getCopyableCounts_givenMoreAgreedRoutes_returnsThemWithTheSameNumberOfQueries(): void
    {
        // Arrange
        $lineup = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        $this->agree($this->createTeamDungeonRoute($this->team, $this->dungeonId), 2, 5, $lineup);
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->service->getCopyableCounts($this->team, Season::findOrFail($this->season->id));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $before = $countQueries();
        $this->agree($this->createTeamDungeonRoute($this->team, $this->dungeonId), 6, 9, $lineup);
        $this->agree($this->createTeamDungeonRoute($this->team, $this->otherDungeonId), 6, 9, $lineup);

        // Act
        $after = $countQueries();

        // Assert
        $this->assertSame($before, $after);
        $this->assertSame([$lineup->id => 3], $this->service->getCopyableCounts($this->team, $this->season)->all());
    }

    /**
     * @return list<array{0: int, 1: int, 2: int}> The route and levels of each agreed route the lineup has of its own
     */
    private function rangesOf(TeamLineup $lineup): array
    {
        return array_values($lineup->agreedRoutes()->orderBy('level_min')->get()
            ->map(static fn(TeamAgreedRoute $agreedRoute): array => [$agreedRoute->dungeon_route_id, $agreedRoute->level_min, $agreedRoute->level_max])
            ->all());
    }

    private function agree(DungeonRoute $dungeonRoute, int $min, int $max, ?TeamLineup $lineup = null): TeamAgreedRoute
    {
        return $this->service->agree($this->team, $dungeonRoute, $this->season, $lineup, new KeyLevelRange($min, $max));
    }

    /**
     * @return int|null The status it renders as, null when it was not refused
     */
    private function replaceExpectingGone(DungeonRoute $dungeonRoute, TeamAgreedRoute $replaces): ?int
    {
        try {
            $this->service->agree($this->team, $dungeonRoute, $this->season, null, new KeyLevelRange(2, 20), $replaces);
        } catch (TeamAgreedRouteGoneException $exception) {
            return $exception->toHttpException()->getStatusCode();
        }

        return null;
    }

    private function assertRefused(
        TeamAgreedRouteRefusal $refusal,
        DungeonRoute           $dungeonRoute,
        ?TeamLineup            $lineup = null,
        KeyLevelRange          $levels = new KeyLevelRange(2, 20),
    ): void {
        $actual = null;

        try {
            $this->service->agree($this->team, $dungeonRoute, $this->season, $lineup, $levels);
        } catch (TeamAgreedRouteRefusedException $exception) {
            $actual = $exception->refusal;
        }

        $this->assertSame($refusal, $actual);
        $this->assertSame(0, $this->team->agreedRoutes()->count());
    }

    private function assertFound(DungeonRoute $expected, bool $isTeamDefault, ?TeamAgreedRouteCoverage $coverage): void
    {
        $this->assertSame($expected->id, $coverage?->agreedRoute->dungeon_route_id);
        $this->assertSame($isTeamDefault, $coverage->isTeamDefault());
    }

    /**
     * @param  array<string, DungeonRoute>            $dungeonRoutes By the name to report each route under
     * @return list<array{0: int, 1: int, 2: string}>
     */
    private function storedRanges(array $dungeonRoutes): array
    {
        $names = [];
        foreach ($dungeonRoutes as $name => $dungeonRoute) {
            $names[$dungeonRoute->id] = $name;
        }

        return array_values($this->team->agreedRoutes()->orderBy('level_min')->get()
            ->map(static fn(TeamAgreedRoute $agreedRoute): array => [
                $agreedRoute->level_min,
                $agreedRoute->level_max,
                $names[$agreedRoute->dungeon_route_id],
            ])
            ->all());
    }

    /**
     * @param array<int, string> $queries
     */
    private function findQueryIndex(array $queries, string $pattern): int
    {
        $matches = preg_grep($pattern, $queries);
        $this->assertNotEmpty($matches, sprintf('No query matches %s', $pattern));

        return (int)array_key_first($matches);
    }
}
