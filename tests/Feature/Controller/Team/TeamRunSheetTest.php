<?php

namespace Tests\Feature\Controller\Team;

use App\Http\Requests\Team\TeamEditFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Service\Season\SeasonServiceInterface;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * The run sheet on a team's Routes tab, on its page and by itself as the page asks for it.
 */
#[Group('Controller')]
#[Group('Team')]
#[Group('TeamRunSheet')]
final class TeamRunSheetTest extends PublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private const string GAP_BUTTON = '#team_run_sheet button.key_level_coverage_gap';

    private const string GAP_TEXT = '#team_run_sheet span.key_level_coverage_gap';

    private Team $team;

    private Season $season;

    /** @var Collection<int, Dungeon> */
    private Collection $dungeons;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        self::assertNotNull($season);

        $this->season   = $season;
        $this->dungeons = $season->dungeons()->where('active', true)->get()->values();
        $this->team     = $this->createTeam();
    }

    #[Test]
    #[TestWith([TeamUserRole::Member, false])]
    #[TestWith([TeamUserRole::Collaborator, false])]
    #[TestWith([TeamUserRole::Moderator, true])]
    #[TestWith([TeamUserRole::Admin, true])]
    public function edit_givenRole_returnsEveryDungeonWithGapsAsButtonsForModeratorsOnly(TeamUserRole $role, bool $hasButtons): void
    {
        // Arrange
        $route = $this->createRoute(0, ['title' => 'Up to nine']);
        $this->assign($route, 4, 9);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page = $this->getPage();

        // Assert
        $gapCount = $this->dungeons->count() + 1;
        $this->assertCount($this->dungeons->count(), $page->querySelectorAll('#team_run_sheet .key_level_coverage_row'));
        $this->assertCount($hasButtons ? $gapCount : 0, $page->querySelectorAll(self::GAP_BUTTON));
        $this->assertCount($hasButtons ? 0 : $gapCount, $page->querySelectorAll(self::GAP_TEXT));

        $choice = $hasButtons ? 'Choose a route' : 'No route assigned';
        $this->assertSame([
            sprintf('+2 – +3 %s', $choice),
            '+4 – +9 Up to nine',
            sprintf('+10 – +%d %s', $this->season->key_level_max, $choice),
        ], $this->texts($page, sprintf('%s .key_level_coverage_lane > li', $this->row(0))));
        $this->assertStringContainsString(
            $route->public_key,
            (string)$page->querySelector(sprintf('%s a.key_level_coverage_bar', $this->row(0)))?->getAttribute('href'),
        );
    }

    #[Test]
    public function view_givenLineups_returnsTheTeamsRoutesMarkedAsSuch(): void
    {
        // Arrange
        $this->createLineup();
        $lineup = $this->createLineup();
        $this->assign($this->createRoute(0, ['title' => 'For all']), 2, 15);
        $this->assign($this->createRoute(0, ['title' => 'For the lineup']), 10, 12, $lineup);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $sheet = $this->parse($this->getRunSheet(['lineup' => $lineup->id]));

        // Assert
        $this->assertSame(
            ['+2 – +9 For all The whole team', '+10 – +12 For the lineup', '+13 – +15 For all The whole team'],
            $this->texts($sheet, sprintf('.key_level_coverage_row[data-dungeon="%s"] .key_level_coverage_bar', $this->dungeon(0)->slug)),
        );
        $this->assertCount(2, $sheet->querySelectorAll('.key_level_coverage_bar.fallback'));
        $this->assertSame([(string)$lineup->name], $this->texts($sheet, '.team_overview_lineup[aria-current]'));
    }

    #[Test]
    public function view_givenSingleLineup_returnsNoDifferenceBetweenItsRoutesAndTheTeams(): void
    {
        // Arrange
        $lineup = $this->createLineup();
        $this->assign($this->createRoute(0), 2, 9);
        $this->assign($this->createRoute(0), 10, 12, $lineup);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $sheet = $this->parse($this->getRunSheet());

        // Assert
        $this->assertCount(2, $sheet->querySelectorAll('.key_level_coverage_bar'));
        $this->assertCount(0, $sheet->querySelectorAll('.fallback, .team_overview_lineup'));
    }

    #[Test]
    public function view_givenOpenRow_returnsTheRoutesOfThatDungeonOnly(): void
    {
        // Arrange
        $this->createRoute(0, ['title' => 'In another dungeon']);
        $this->createRoute(1, ['title' => 'First route']);
        $this->createRoute(1, ['title' => 'Second route']);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $closed = $this->parse($this->getRunSheet());
        $open   = $this->parse($this->getRunSheet(['open' => $this->dungeon(1)->slug, 'dungeon' => $this->dungeon(0)->slug]));

        // Assert
        $this->assertCount(0, $closed->querySelectorAll('.leaderboard_row, [aria-expanded="true"]:not(.menu_actions_btn)'));
        $this->assertSame(['First route', 'Second route'], $this->texts($open, '.leaderboard_row .leaderboard_title a'));
        $this->assertSame(
            [sprintf('2 routes %s', __($this->dungeon(1)->name))],
            $this->texts($open, '.key_level_coverage_toggle[aria-expanded="true"]'),
        );
        $this->assertCount(0, $open->querySelectorAll('.team_overview_assign'));
    }

    #[Test]
    #[TestWith([10, 15, 12, 15])]
    #[TestWith([20, 20, 12, 18])]
    #[TestWith([2, 25, 12, 18])]
    public function view_givenGapToFill_returnsTheLevelsOfTheRouteWithinIt(int $routeMin, int $routeMax, int $expectedMin, int $expectedMax): void
    {
        // Arrange
        $this->createRoute(0, ['level_min' => $routeMin, 'level_max' => $routeMax]);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $sheet = $this->parse($this->getRunSheet(['open' => $this->dungeon(0)->slug, 'open_min' => 12, 'open_max' => 18]));

        // Assert
        $button = $sheet->querySelector('.team_overview_assign');
        $this->assertSame(
            [(string)$expectedMin, (string)$expectedMax],
            [$button?->getAttribute('data-level-min'), $button?->getAttribute('data-level-max')],
        );
        $this->assertSame(
            [sprintf('Choose a route for %s +12 – +18', __($this->dungeon(0)->name))],
            $this->texts($sheet, '.team_run_sheet_routes_heading'),
        );
    }

    #[Test]
    #[TestWith([TeamUserRole::Moderator, 1])]
    #[TestWith([TeamUserRole::Member, 0])]
    public function view_givenAssignedRouteThatIsUnpublished_returnsAGapWithAHintForModerators(TeamUserRole $role, int $expectedHints): void
    {
        // Arrange
        $this->assign($this->createRoute(0, [
            'title'              => 'Not for your eyes',
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]), 5, 8);
        $this->createRoute(1);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $sheet = $this->parse($this->getRunSheet());

        // Assert
        $this->assertCount(0, $sheet->querySelectorAll('.key_level_coverage_bar'));
        $this->assertCount($this->dungeons->count(), $sheet->querySelectorAll('.key_level_coverage_gap'));
        $hints = $sheet->querySelectorAll(sprintf('[data-dungeon="%s"] .key_level_coverage_hidden', $this->dungeon(0)->slug));
        $this->assertCount($expectedHints, $hints);
        $this->assertCount($expectedHints, $sheet->querySelectorAll('.key_level_coverage_hidden'));
        if ($expectedHints > 0) {
            $this->assertStringContainsString('+5 – +8', (string)$hints->item(0)?->getAttribute('title'));
        }
        $this->assertStringNotContainsString('Not for your eyes', (string)$sheet->body?->innerHTML);
    }

    /**
     * @param array{0: int, 1: int}|null $lineupLevels
     */
    #[Test]
    #[TestWith([null, false, '+5 – +12'])]
    #[TestWith([[5, 12], false, null])]
    #[TestWith([[7, 9], false, '+5 – +6, +10 – +12'])]
    #[TestWith([[7, 9], true, '+5 – +6, +7 – +9, +10 – +12'])]
    public function view_givenTheTeamsRouteIsUnpublished_returnsTheHintOnlyWhereTheLineupHasNoRoute(
        ?array  $lineupLevels,
        bool    $isLineupRouteUnpublished,
        ?string $expected,
    ): void {
        // Arrange
        $unpublished = ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]];
        $lineup      = $this->createLineup();
        $this->assign($this->createRoute(0, $unpublished), 5, 12);
        $this->createRoute(1);
        if ($lineupLevels !== null) {
            $this->assign($this->createRoute(0, $isLineupRouteUnpublished ? $unpublished : []), $lineupLevels[0], $lineupLevels[1], $lineup);
        }
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $sheet = $this->parse($this->getRunSheet(['lineup' => $lineup->id]));

        // Assert
        $this->assertCount($this->dungeons->count(), $sheet->querySelectorAll('.key_level_coverage_row'));
        $this->assertSame(
            $expected === null ? null : __('view_common.dungeonroute.coverage.keylevel.hidden_levels', ['levels' => $expected]),
            $sheet->querySelector('.key_level_coverage_hidden')?->getAttribute('title'),
        );
    }

    #[Test]
    public function view_givenALineupThatWasDeleted_returnsANoticeWithTheLineupShownInstead(): void
    {
        // Arrange
        $lineup  = $this->createLineup();
        $deleted = $this->createLineup();
        $this->createRoute(0);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $before = $this->parse($this->getRunSheet(['lineup' => $deleted->id, 'level' => 999]));
        $deleted->delete();
        $after = $this->parse($this->getRunSheet(['lineup' => $deleted->id, 'level' => 999]));

        // Assert
        $this->assertSame([], $this->texts($before, '.team_overview_notices p'));
        $this->assertSame(
            [__('view_team.overview.notices.lineup_gone', ['lineup' => $lineup->name])],
            $this->texts($after, '.team_overview_notices p'),
        );
    }

    #[Test]
    public function view_givenDungeonOutsideTheSeason_returnsTheSheetWithEveryRowClosed(): void
    {
        // Arrange
        $this->createRoute(0);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $sheet = $this->parse($this->getRunSheet(['open' => 'no-such-dungeon']));

        // Assert
        $this->assertCount($this->dungeons->count(), $sheet->querySelectorAll('.key_level_coverage_row'));
        $this->assertCount(0, $sheet->querySelectorAll('.leaderboard_row'));
    }

    #[Test]
    public function edit_givenTeamWithoutRoutes_returnsNoRunSheet(): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Admin));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertCount(1, $page->querySelectorAll('#team_run_sheet .team_run_sheet_content'));
        $this->assertCount(0, $page->querySelectorAll('.key_level_coverage'));
    }

    #[Test]
    #[TestWith([null, Response::HTTP_FORBIDDEN])]
    #[TestWith([TeamUserRole::Member, Response::HTTP_OK])]
    public function view_givenRole_returnsExpectedStatus(?TeamUserRole $role, int $expectedStatus): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $response = $this->getRunSheet();

        // Assert
        $response->assertStatus($expectedStatus);
    }

    /**
     * @param array<string, int> $levels
     */
    #[Test]
    #[TestWith([['open_min' => 5], 'open_max'])]
    #[TestWith([['open_min' => 9, 'open_max' => 8], 'open_max'])]
    #[TestWith([['open_min' => 1, 'open_max' => 8], 'open_min'])]
    #[TestWith([['open_min' => 5, 'open_max' => 999], 'open_max'])]
    public function view_givenLevelsThatAreNoGap_returnsUnprocessable(array $levels, string $invalidField): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $response = $this->getRunSheet(['open' => $this->dungeon(0)->slug, ...$levels]);

        // Assert
        $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
    }

    #[Test]
    public function view_givenLineup_returnsItRememberedWithTheDungeonOfTheOverview(): void
    {
        // Arrange
        $this->createRoute(0);
        $this->createLineup();
        $lineup = $this->createLineup();
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $response = $this->getRunSheet([
            'lineup'  => $lineup->id,
            'dungeon' => $this->dungeon(1)->slug,
            'level'   => 7,
            'open'    => $this->dungeon(0)->slug,
        ]);

        // Assert
        $this->assertSame(
            ['lineup' => (string)$lineup->id, 'dungeon' => $this->dungeon(1)->slug, 'level' => 7],
            json_decode((string)$response->getCookie(TeamEditFormRequest::getOverviewCookieName($this->team))?->getValue(), true),
        );
    }

    #[Test]
    #[TestWith([TeamUserRole::Member, false])]
    #[TestWith([TeamUserRole::Moderator, true])]
    public function view_givenAssignedRouteFromAnEarlierSeason_returnsItInItsPlaceMarkedAndCountedApart(TeamUserRole $role, bool $isModerator): void
    {
        // Arrange
        $earlierSeason = $this->createSeason([], [$this->dungeon(0)->id]);
        $this->assign($this->createRoute(0, ['title' => 'From before', 'season_id' => $earlierSeason->id]), 4, 9);
        $this->assign($this->createRoute(1), 4, 9);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $sheet = $this->parse($this->getRunSheet(['open' => $this->dungeon(0)->slug]));

        // Assert
        $madeFor = sprintf('Made for %s', __($earlierSeason->name_long));
        $this->assertSame([sprintf('+4 – +9 From before %s', $madeFor)], $this->texts($sheet, '.key_level_coverage_bar.outdated'));
        $this->assertCount(2, $sheet->querySelectorAll('.key_level_coverage_bar'));
        $this->assertSame([$madeFor], $this->texts($sheet, '.team_overview_earlier_season'));
        $this->assertCount($isModerator ? 1 : 0, $sheet->querySelectorAll('.team_overview_continue'));
        $text = implode(' ', $this->texts($sheet, 'p'));
        $this->assertSame($isModerator, str_contains($text, '1 dungeon has an assigned route from an earlier season'));
        $this->assertSame($isModerator, str_contains($text, sprintf('%d dungeons have no assigned route', $this->dungeons->count() - 2)));
    }

    #[Test]
    #[TestWith([TeamUserRole::Member])]
    #[TestWith([TeamUserRole::Moderator])]
    public function view_givenMoreRoutesAndDungeons_returnsThemWithTheSameNumberOfQueries(TeamUserRole $role): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, $role));
        $this->createLineup(withSlot: true);
        $lineup        = $this->createLineup(withSlot: true);
        $open          = ['lineup' => $lineup->id, 'open' => $this->dungeon(0)->slug];
        $earlierSeason = $this->createSeason([], $this->dungeons->pluck('id')->all());
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(0, $earlierSeason), 2, 3);
        // Fills what is cached between requests
        $this->getRunSheet($open)->assertOk();

        // Act
        $queryCount = $this->countQueries(fn(): TestResponse => $this->getRunSheet($open));
        foreach ($this->dungeons->keys() as $dungeonIndex) {
            $this->assign($this->createRouteWithOwnAuthorAndMappingVersion($dungeonIndex, $earlierSeason), 5, 6);
            $this->assign($this->createRouteWithOwnAuthorAndMappingVersion($dungeonIndex), 8, 9, $lineup);
        }
        $response       = null;
        $moreQueryCount = $this->countQueries(function () use (&$response, $open): void {
            $response = $this->getRunSheet($open);
        });

        // Assert
        self::assertNotNull($response);
        $sheet = $this->parse($response);
        $this->assertCount(1 + 2 * $this->dungeons->count(), $sheet->querySelectorAll('.key_level_coverage_bar'));
        $this->assertCount(3, $sheet->querySelectorAll('.leaderboard_row'));
        $this->assertCount(1 + $this->dungeons->count(), $sheet->querySelectorAll('.key_level_coverage_bar.outdated'));
        $this->assertGreaterThan(0, $queryCount);
        $this->assertSame($queryCount, $moreQueryCount);
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    private function getPage(): HTMLDocument
    {
        $response = $this->get(route('team.edit', ['team' => $this->team]));
        $response->assertOk();

        return $this->parse($response);
    }

    /**
     * @param  array<string, mixed>   $query
     * @return TestResponse<Response>
     */
    private function getRunSheet(array $query = []): TestResponse
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
            ->get(route('ajax.team.runsheet', ['team' => $this->team, ...$query]));
    }

    /**
     * @param TestResponse<Response> $response
     */
    private function parse(TestResponse $response): HTMLDocument
    {
        return HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
    }

    private function row(int $dungeonIndex): string
    {
        return sprintf('#team_run_sheet .key_level_coverage_row[data-dungeon="%s"]', $this->dungeon($dungeonIndex)->slug);
    }

    /**
     * @return list<string>
     */
    private function texts(HTMLDocument $page, string $selector): array
    {
        return array_map(
            static fn(Element $element): string => trim((string)preg_replace('/\s+/u', ' ', (string)$element->textContent)),
            array_values(iterator_to_array($page->querySelectorAll($selector))),
        );
    }

    private function dungeon(int $index): Dungeon
    {
        return $this->dungeons->get($index) ?? self::fail('The season has too few dungeons');
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(int $dungeonIndex, array $attributes = []): DungeonRoute
    {
        return $this->createTeamDungeonRoute($this->team, $this->dungeon($dungeonIndex)->id, $attributes);
    }

    private function createRouteWithOwnAuthorAndMappingVersion(int $dungeonIndex, ?Season $earlierSeason = null): DungeonRoute
    {
        $mappingVersionIds = $this->dungeon($dungeonIndex)->mappingVersions()->orderBy('id')->pluck('id');

        return $this->createRoute($dungeonIndex, [
            'author_id'          => $this->createTeamUser($this->team, TeamUserRole::Collaborator)->id,
            'mapping_version_id' => $mappingVersionIds->get($this->team->dungeonRoutes()->count() % $mappingVersionIds->count()),
            'season_id'          => $earlierSeason->id ?? $this->season->id,
        ]);
    }

    private function createLineup(bool $withSlot = false): TeamLineup
    {
        $lineup = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        if ($withSlot) {
            TeamLineupSlot::factory()->create(['team_lineup_id' => $lineup->id]);
        }

        return $lineup;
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
