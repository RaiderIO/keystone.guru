<?php

namespace Tests\Feature\App\Service\Team;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;
use App\Service\Team\Enums\TeamOverviewNotice;
use App\Service\Team\TeamOverviewServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
#[Group('TeamOverview')]
final class TeamOverviewServiceTest extends PublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private TeamOverviewServiceInterface $service;

    private Team $team;

    private Season $season;

    private Dungeon $dungeon;

    private Dungeon $otherDungeon;

    private Dungeon $dungeonOutsideSeason;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TeamOverviewServiceInterface::class);

        $dungeons = Dungeon::query()->where('active', true)->whereNotNull('challenge_mode_id')->orderBy('id')->limit(3)->get();
        // Key levels 2 up to and including 25
        $this->season = $this->createSeason([], $dungeons->take(2)->modelKeys());

        // In the order the season shows them
        [$this->dungeon, $this->otherDungeon] = $this->season->dungeons()->get()->all();
        [, , $this->dungeonOutsideSeason]     = $dungeons->all();
        $this->team                           = $this->createTeam();
    }

    #[Test]
    public function getOverview_givenNoSeason_returnsNull(): void
    {
        // Act & Assert
        $this->assertNull($this->service->getOverview($this->team, null, null, new TeamOverviewChoice(), new TeamOverviewChoice()));
        $this->assertSame($this->season->id, $this->overview()->season->id);
    }

    #[Test]
    public function getOverview_givenTeamWithoutRoutes_returnsTheFirstDungeonAndLowestLevel(): void
    {
        // Act
        $overview = $this->overview();

        // Assert
        $this->assertSame(0, $overview->getTeamDungeonRouteCount());
        $this->assertSame($this->dungeon->id, $overview->dungeon->id);
        $this->assertSame(2, $overview->keyLevel);
        $this->assertNull($overview->lineup);
        $this->assertNull($overview->getAnswer());
        $this->assertSame([], $overview->notices);
    }

    #[Test]
    public function getOverview_givenNoChoice_returnsTheFirstDungeonAndLevelWithAnAssignedRoute(): void
    {
        // Arrange
        $this->createTeamDungeonRoute($this->team, $this->dungeon->id);
        $assignedRoute = $this->createTeamDungeonRoute($this->team, $this->otherDungeon->id);
        $this->assign($assignedRoute, 12, 14);

        // Act
        $overview = $this->overview();

        // Assert
        $this->assertSame($this->otherDungeon->id, $overview->dungeon->id);
        $this->assertSame(12, $overview->keyLevel);
        $this->assertSame($assignedRoute->id, $overview->getAnswerDungeonRoute()?->id);
        $this->assertSame(2, $overview->getTeamDungeonRouteCount());
    }

    #[Test]
    public function getOverview_givenNoAssignedRoute_returnsTheFirstDungeonWithARoute(): void
    {
        // Arrange
        $this->createTeamDungeonRoute($this->team, $this->otherDungeon->id);

        // Act
        $overview = $this->overview();

        // Assert
        $this->assertSame($this->otherDungeon->id, $overview->dungeon->id);
        $this->assertNull($overview->getAnswerDungeonRoute());
    }

    #[Test]
    public function getOverview_givenRoutesOrAssignedRoutes_returnsWhetherTheTeamIsStarting(): void
    {
        // Arrange
        $lineup      = $this->createLineup();
        $otherLineup = $this->createLineup();
        $choice      = new TeamOverviewChoice((string)$lineup->id);

        // Act
        $withoutRoutes = $this->overview($choice)->isStarting;
        $dungeonRoute  = $this->createTeamDungeonRoute($this->team, $this->dungeon->id);
        $withRoute     = $this->overview($choice)->isStarting;

        $ofOtherLineup         = $this->assign($dungeonRoute, 2, 10, $otherLineup);
        $withOtherLineupsRoute = $this->overview($choice)->isStarting;
        $ofOtherLineup->delete();

        $this->assign($this->createTeamDungeonRoute($this->team, $this->dungeonOutsideSeason->id), 2, 10);
        $withRouteOutsideSeason = $this->overview($choice)->isStarting;

        // Assert
        $this->assertSame(
            [false, true, false, false],
            [$withoutRoutes, $withRoute, $withOtherLineupsRoute, $withRouteOutsideSeason],
        );
    }

    #[Test]
    public function getOverview_givenRememberedChoice_returnsItOnlyWhereNothingIsChosen(): void
    {
        // Arrange
        $lineup     = $this->createLineup();
        $remembered = $this->createLineup();

        // Act
        $rememberedOverview = $this->overview(
            remembered: new TeamOverviewChoice((string)$remembered->id, $this->otherDungeon->slug, 11),
        );
        $chosenOverview = $this->overview(
            new TeamOverviewChoice((string)$lineup->id, $this->dungeon->slug, 4),
            new TeamOverviewChoice((string)$remembered->id, $this->otherDungeon->slug, 11),
        );

        // Assert
        $this->assertSame([$remembered->id, $this->otherDungeon->id, 11], $this->shown($rememberedOverview));
        $this->assertSame([$lineup->id, $this->dungeon->id, 4], $this->shown($chosenOverview));
    }

    #[Test]
    public function getOverview_givenOutdatedChoice_returnsTheNearestThingWithNotices(): void
    {
        // Arrange
        $lineup = $this->createLineup();
        $this->createLineup();

        // Act
        $overview = $this->overview(new TeamOverviewChoice('999999999', $this->dungeonOutsideSeason->slug, 40));

        // Assert
        $this->assertSame([$lineup->id, $this->dungeon->id, 25], $this->shown($overview));
        $this->assertSame([
            TeamOverviewNotice::LineupGone,
            TeamOverviewNotice::DungeonNotInSeason,
            TeamOverviewNotice::LevelNotInSeason,
        ], $overview->notices);
    }

    #[Test]
    public function getOverview_givenOutdatedRememberedChoice_returnsNoNotices(): void
    {
        // Act
        $overview = $this->overview(remembered: new TeamOverviewChoice('999999999', $this->dungeonOutsideSeason->slug, 40));

        // Assert
        $this->assertSame([null, $this->dungeon->id, 25], $this->shown($overview));
        $this->assertSame([], $overview->notices);
    }

    #[Test]
    public function getOverview_givenLineupOfAnotherTeam_returnsNoticeAndOwnLineup(): void
    {
        // Arrange
        $lineup      = $this->createLineup();
        $otherLineup = TeamLineup::factory()->create(['team_id' => $this->createTeam()->id]);

        // Act
        $overview = $this->overview(new TeamOverviewChoice((string)$otherLineup->id, null, null));

        // Assert
        $this->assertSame($lineup->id, $overview->lineup?->id);
        $this->assertSame([TeamOverviewNotice::LineupGone], $overview->notices);
    }

    #[Test]
    public function getOverview_givenUserInTheSecondLineup_returnsThatLineup(): void
    {
        // Arrange
        $user        = $this->createTeamUser($this->team, TeamUserRole::Member);
        $firstLineup = $this->createLineup();
        $userLineup  = $this->createLineup();
        TeamLineupSlot::factory()->create(['team_lineup_id' => $userLineup->id, 'user_id' => $user->id]);

        // Act & Assert
        $this->assertSame($userLineup->id, $this->overview(user: $user)->lineup?->id);
        $this->assertSame($firstLineup->id, $this->overview()->lineup?->id);
    }

    #[Test]
    #[TestWith([1, false])]
    #[TestWith([2, true])]
    public function getChoice_givenLineups_returnsTheLineupOnlyWhenThereIsAChoice(int $lineupCount, bool $expected): void
    {
        // Arrange
        $lineup = $this->createLineup();
        for ($i = 1; $i < $lineupCount; $i++) {
            $this->createLineup();
        }

        // Act
        $overview = $this->overview();

        // Assert
        $this->assertSame($lineup->id, $overview->lineup?->id);
        $this->assertSame($expected, $overview->hasLineupChoice());
        $this->assertSame($expected, $overview->getAssignedRouteContext()['hasLineupChoice']);
        $this->assertSame($expected ? (string)$lineup->id : null, $overview->getChoice()->lineup);
    }

    #[Test]
    public function getAnswer_givenLineupRouteAndTeamDefault_returnsTheOneForTheLevel(): void
    {
        // Arrange
        $lineup      = $this->createLineup();
        $teamRoute   = $this->createTeamDungeonRoute($this->team, $this->dungeon->id);
        $lineupRoute = $this->createTeamDungeonRoute($this->team, $this->dungeon->id);
        $this->assign($teamRoute, 2, 15);
        $this->assign($lineupRoute, 10, 12, $lineup);

        // Act
        $answers = array_map(function (int $level): array {
            $overview = $this->overview(new TeamOverviewChoice(null, $this->dungeon->slug, $level));
            $answer   = $overview->getAnswer();

            return [$overview->getAnswerDungeonRoute()?->id, $answer?->levels->min, $answer?->levels->max, $answer?->isTeamDefault()];
        }, [9, 10, 13, 16]);

        // Assert
        $this->assertSame([
            [$teamRoute->id, 2, 9, true],
            [$lineupRoute->id, 10, 12, false],
            [$teamRoute->id, 13, 15, true],
            [null, null, null, null],
        ], $answers);
    }

    #[Test]
    public function getOverview_givenAssignedRouteThatIsUnpublished_returnsNoAnswerButKeepsItInWhatCanChange(): void
    {
        // Arrange
        $route         = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $assignedRoute = $this->assign($route, 2, 10);

        // Act
        $overview = $this->overview(new TeamOverviewChoice(null, $this->dungeon->slug, 5));

        // Assert
        $this->assertNull($overview->getAnswerDungeonRoute());
        $this->assertCount(0, $overview->dungeonRoutes);
        $this->assertSame([$assignedRoute->id], $overview->assignedRoutes->pluck('id')->all());
    }

    #[Test]
    public function getOverview_givenTeamRoutes_returnsTheVisibleOnesAssignedFirstThenByLevel(): void
    {
        // Arrange
        $highRoute = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 15, 'level_max' => 20]);
        $lowRoute  = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 4, 'level_max' => 8]);
        $assigned  = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 18, 'level_max' => 20]);
        $worldWide = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, [
            'level_min'          => 9,
            'level_max'          => 10,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
        $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['expires_at' => now()->addHour()]);
        $this->createTeamDungeonRoute($this->team, $this->otherDungeon->id);
        $this->createTeamDungeonRoute($this->createTeam(), $this->dungeon->id);
        $this->assign($assigned, 18, 20);

        // Act
        $overview = $this->overview(new TeamOverviewChoice(null, $this->dungeon->slug, null));

        // Assert
        $this->assertSame([$assigned->id, $lowRoute->id, $worldWide->id, $highRoute->id], $overview->dungeonRoutes->pluck('id')->all());
        $this->assertSame(5, $overview->getTeamDungeonRouteCount());
    }

    #[Test]
    public function getProposedLevels_givenRoutes_returnsTheirOwnLevelsUnlessAlreadyAssigned(): void
    {
        // Arrange
        $route        = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 6, 'level_max' => 9]);
        $assigned     = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 6, 'level_max' => 9]);
        $outsideRange = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['level_min' => 28, 'level_max' => 30]);
        $this->assign($assigned, 10, 12);

        // Act
        $overview = $this->overview(new TeamOverviewChoice(null, $this->dungeon->slug, 17));

        // Assert
        $proposed = array_map(
            static fn(DungeonRoute $dungeonRoute): string => $overview->getProposedLevels($dungeonRoute)->getLabel(),
            [$route, $assigned, $outsideRange],
        );
        $this->assertSame(['+6 – +9', '+17', '+17'], $proposed);
    }

    #[Test]
    public function getOverview_givenAssignedRouteFromAnEarlierSeason_returnsItAsTheAnswerButNotAsSettled(): void
    {
        // Arrange
        $earlierSeason = $this->createSeason(['start' => now()->subYears(3)], [$this->dungeon->id]);
        $outdated      = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['season_id' => $earlierSeason->id]);
        $current       = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['season_id' => $this->season->id]);
        $this->assign($outdated, 5, 9);

        // Act
        $before = $this->overview();
        $this->assign($current, 10, 12);
        $after = $this->overview();

        // Assert
        $this->assertSame($outdated->id, $before->getAnswer()?->assignedRoute->dungeon_route_id);
        $this->assertSame($earlierSeason->id, $before->getEarlierSeason($outdated)?->id);
        $this->assertSame([false, true], [$before->hasAssignedRoute($this->dungeon), $before->hasOutdatedAssignedRoute($this->dungeon)]);
        $this->assertSame([true, false], [$after->hasAssignedRoute($this->dungeon), $after->hasOutdatedAssignedRoute($this->dungeon)]);
        $this->assertSame(
            [[false, false], [false, true], [true, false]],
            array_map(fn(int $level): array => [
                $after->hasAssignedRoute($this->dungeon, $level),
                $after->hasOutdatedAssignedRoute($this->dungeon, $level),
            ], [4, 9, 10]),
        );
        $row = $before->getKeyLevelCoverageRows()->firstOrFail();
        $this->assertSame([false, true], [$row->hasRoute(), $row->hasOutdatedRoute()]);
    }

    #[Test]
    public function getOverview_givenRouteWithoutASeasonOrForAnUpcomingOne_returnsItAsSettled(): void
    {
        // Arrange
        $upcomingSeason = $this->createSeason(['start' => now()->addWeeks(4)]);
        $withoutSeason  = $this->createTeamDungeonRoute($this->team, $this->dungeon->id, ['season_id' => null]);
        $upcoming       = $this->createTeamDungeonRoute($this->team, $this->otherDungeon->id, ['season_id' => $upcomingSeason->id]);
        $this->assign($withoutSeason, 5, 9);
        $this->assign($upcoming, 5, 9);

        // Act
        $overview = $this->overview();

        // Assert
        $this->assertSame([null, null], [$overview->getEarlierSeason($withoutSeason), $overview->getEarlierSeason($upcoming)]);
        $this->assertSame([true, true], [$overview->hasAssignedRoute($this->dungeon), $overview->hasAssignedRoute($this->otherDungeon)]);
    }

    private function overview(
        TeamOverviewChoice $choice = new TeamOverviewChoice(),
        TeamOverviewChoice $remembered = new TeamOverviewChoice(),
        ?User              $user = null,
    ): TeamOverview {
        $overview = $this->service->getOverview($this->team, $this->season, $user, $choice, $remembered);
        self::assertNotNull($overview);

        return $overview;
    }

    /**
     * @return array{0: int|null, 1: int, 2: int}
     */
    private function shown(TeamOverview $overview): array
    {
        return [$overview->lineup?->id, $overview->dungeon->id, $overview->keyLevel];
    }

    private function createLineup(): TeamLineup
    {
        return TeamLineup::factory()->create(['team_id' => $this->team->id]);
    }

    private function assign(DungeonRoute $dungeonRoute, int $min, int $max, ?TeamLineup $lineup = null): TeamAssignedRoute
    {
        return TeamAssignedRoute::factory()->forDungeonRoute($dungeonRoute)->create([
            'team_lineup_id' => $lineup?->id,
            'level_min'      => $min,
            'level_max'      => $max,
        ]);
    }
}
