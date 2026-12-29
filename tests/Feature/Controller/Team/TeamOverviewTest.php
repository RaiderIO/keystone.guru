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
 * The overview of a team, on its page and by itself as the page asks for it after a choice.
 */
#[Group('Controller')]
#[Group('Team')]
#[Group('TeamOverview')]
final class TeamOverviewTest extends PublicTestCase
{
    use CreatesSeason;
    use CreatesTeam;

    private const string ASSIGN_BUTTON = '.team_overview_assign';

    private const string ADD_ROUTES_BUTTON = '#team_overview .team_overview_add_routes';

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
        $this->dungeons = $season->dungeons()->where('active', true)->get();
        $this->team     = $this->createTeam();
    }

    #[Test]
    public function edit_givenChoiceInTheAddress_returnsTheAssignedRouteForIt(): void
    {
        // Arrange
        $teamRoute   = $this->createRoute(1, ['title' => 'For the whole team']);
        $lineupRoute = $this->createRoute(1, ['title' => 'For the second lineup']);
        $this->createLineup();
        $lineup = $this->createLineup();
        $this->assign($teamRoute, 2, 15);
        $this->assign($lineupRoute, 10, 12, $lineup);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $forLineup = $this->getPage(['lineup' => $lineup->id, 'dungeon' => $this->dungeon(1)->slug, 'level' => 11]);
        $forTeam   = $this->getPage(['lineup' => $lineup->id, 'dungeon' => $this->dungeon(1)->slug, 'level' => 14]);

        // Assert
        $this->assertSame('For the second lineup', $this->text($forLineup, '#team_overview_answer .hero_title'));
        $this->assertSame('+10 – +12', $this->text($forLineup, '.team_overview_answer_levels'));
        $this->assertSame(sprintf('Assigned for %s', $lineup->name), $this->text($forLineup, '.team_overview_answer_source'));
        $this->assertSame('For the whole team', $this->text($forTeam, '#team_overview_answer .hero_title'));
        $this->assertSame('+13 – +15', $this->text($forTeam, '.team_overview_answer_levels'));
        $this->assertStringContainsString("The whole team's route for +2 – +15.", $this->text($forTeam, '.team_overview_answer_source'));
        $this->assertStringContainsString(
            $teamRoute->public_key,
            (string)$forTeam->querySelector('#team_overview_answer .hero_open')?->getAttribute('href'),
        );
        $this->assertSame(
            [(string)$lineup->name, __($this->dungeon(1)->name), '14 route assigned'],
            $this->texts($forTeam, '#team_overview [aria-current]'),
        );
    }

    #[Test]
    public function edit_givenLinkFromTheOverview_returnsTheAssignedRouteInThreeClicks(): void
    {
        // Arrange
        $this->assign($this->createRoute(0), 2, 5);
        $route = $this->createRoute(2, ['title' => 'Three clicks away']);
        $this->assign($route, 7, 9);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $page      = $this->getPage();
        $dungeon   = $this->follow($page, sprintf('#team_overview_dungeon_%d', $this->dungeon(2)->id));
        $answer    = $this->follow($dungeon, '#team_overview_level_8');
        $openRoute = $answer->querySelector('#team_overview_answer .hero_open')?->getAttribute('href');

        // Assert
        $this->assertStringContainsString($route->public_key, (string)$openRoute);
    }

    #[Test]
    public function edit_givenOutdatedLink_returnsThePageWithWhatIsLeftOfIt(): void
    {
        // Arrange
        $this->assign($this->createRoute(0, ['title' => 'Still there']), 2, $this->season->key_level_max);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $page = $this->getPage(['lineup' => 999999999, 'dungeon' => 'no-such-dungeon', 'level' => 99]);

        // Assert
        $this->assertSame('Still there', $this->text($page, '#team_overview_answer .hero_title'));
        $this->assertCount(3, $page->querySelectorAll('#team_overview .team_overview_notices p'));
        $this->assertSame(
            sprintf('?dungeon=%s&level=%d', $this->dungeon(0)->slug, $this->season->key_level_max),
            strstr((string)$page->querySelector('.team_overview_content')?->getAttribute('data-url'), '?'),
        );
    }

    #[Test]
    public function edit_givenValuesThatAreNotText_returnsThePage(): void
    {
        // Arrange
        $this->createRoute(0);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $page = $this->getPage(['lineup' => ['a'], 'dungeon' => ['b' => 'c'], 'level' => '-1']);

        // Assert
        $this->assertCount(1, $page->querySelectorAll('#team_overview_answer'));
        $this->assertCount(0, $page->querySelectorAll('.team_overview_notices'));
    }

    #[Test]
    public function edit_givenOldNameInTheAddress_returnsARedirectThatKeepsTheChoice(): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $response = $this->get(sprintf('/team/%s-an-old-name?dungeon=%s&level=12&other=1', $this->team->public_key, $this->dungeon(1)->slug));

        // Assert
        $response->assertRedirect(route('team.edit', ['team' => $this->team, 'dungeon' => $this->dungeon(1)->slug, 'level' => 12]));
    }

    #[Test]
    #[TestWith([0, 0])]
    #[TestWith([1, 0])]
    #[TestWith([2, 2])]
    public function edit_givenLineups_returnsTheLineupRowOnlyWhenThereIsAChoice(int $lineupCount, int $expected): void
    {
        // Arrange
        $this->assign($this->createRoute(0), 2, 10);
        for ($i = 0; $i < $lineupCount; $i++) {
            $this->createLineup();
        }
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertCount(1, $page->querySelectorAll('#team_overview_answer .hero_open'));
        $this->assertCount($expected, $page->querySelectorAll('#team_overview .team_overview_lineup'));
        $this->assertCount($expected === 0 ? 0 : 1, $page->querySelectorAll('.team_overview_answer_source'));
    }

    /**
     * @param array<int, string> $expected
     */
    #[Test]
    #[TestWith([TeamUserRole::Collaborator, 0, []])]
    #[TestWith([TeamUserRole::Collaborator, 1, []])]
    #[TestWith([TeamUserRole::Collaborator, 2, ['Lineup 1', 'Lineup 2']])]
    #[TestWith([TeamUserRole::Moderator, 0, ['Different routes when somebody else tanks? Make a lineup for each tank.', 'New lineup']])]
    #[TestWith([TeamUserRole::Moderator, 1, ['Lineup 1', 'New lineup']])]
    #[TestWith([TeamUserRole::Moderator, 2, ['Lineup 1', 'Lineup 2', 'New lineup']])]
    public function edit_givenRole_returnsTheLineupsAndForModeratorsTheWayToMakeOne(TeamUserRole $role, int $lineupCount, array $expected): void
    {
        // Arrange
        $this->assign($this->createRoute(0), 2, 10);
        for ($i = 1; $i <= $lineupCount; $i++) {
            $this->createLineup()->update(['name' => sprintf('Lineup %d', $i)]);
        }
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertSame($expected, $this->texts($page, '#team_overview .team_overview_lineups > li'));
        // With a single lineup there is nothing to choose
        $this->assertCount($lineupCount > 1 ? 2 : 0, $page->querySelectorAll('#team_overview .team_overview_lineups a'));
        $this->assertCount($role === TeamUserRole::Moderator ? 1 : 0, $page->querySelectorAll('#team_lineup_modal'));
    }

    #[Test]
    #[TestWith([TeamUserRole::Collaborator, 2, null, 0])]
    #[TestWith([TeamUserRole::Moderator, 0, 'Different routes when somebody else tanks? Make a lineup for each tank.', 0])]
    #[TestWith([TeamUserRole::Moderator, 1, 'The overview shows the routes of this lineup. Add a second one and everybody can switch between the two there.', 0])]
    #[TestWith([TeamUserRole::Moderator, 2, 'Everybody can switch between these on the overview. It opens on the lineup you play in, or else on the first one.', 4])]
    public function edit_givenRole_returnsTheLineupSettingsForModerators(TeamUserRole $role, int $lineupCount, ?string $explanation, int $moveButtons): void
    {
        // Arrange
        for ($i = 0; $i < $lineupCount; $i++) {
            $this->createLineup(true);
        }
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page = $this->getPage();

        // Assert
        $isModerator = $role === TeamUserRole::Moderator;
        $this->assertSame($isModerator ? [$explanation] : [], $this->texts($page, '#settings #lineups .team_lineups_content > p'));
        foreach (['.team_lineups_edit', '.team_lineups_delete', '.team_lineups_party img'] as $selector) {
            $this->assertCount($isModerator ? $lineupCount : 0, $page->querySelectorAll($selector), $selector);
        }
        $this->assertCount($moveButtons, $page->querySelectorAll('.team_lineups_move'));
    }

    #[Test]
    #[TestWith([TeamUserRole::Member, 0])]
    #[TestWith([TeamUserRole::Collaborator, 0])]
    #[TestWith([TeamUserRole::Moderator, 3])]
    #[TestWith([TeamUserRole::Admin, 3])]
    public function edit_givenRole_returnsTheSameRoutesAndTheAssignButtonsForModerators(TeamUserRole $role, int $expectedButtons): void
    {
        // Arrange
        $assigned = $this->createRoute(0, ['title' => 'Assigned']);
        $this->createRoute(0, ['title' => 'Public', 'published_state_id' => PublishedState::ALL[PublishedState::WORLD]]);
        $this->createRoute(0, ['title' => 'Not published', 'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $this->createRoute(0, ['title' => 'Of a sandbox', 'expires_at' => now()->addHour()]);
        $this->assign($assigned, 2, 10);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page          = $this->getPage();
        $titlesInTable = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(sprintf('/ajax/routes?%s', http_build_query([
                'draw'            => 1,
                'start'           => 0,
                'length'          => 25,
                'columns'         => [['data' => 'title', 'name' => 'title', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]],
                'order'           => [['column' => 0, 'dir' => 'asc']],
                'search'          => ['value' => '', 'regex' => 'false'],
                'team_public_key' => $this->team->public_key,
            ])))
            ->json('data.*.title');

        // Assert
        $titles = $this->texts($page, '#team_overview .leaderboard_title a');
        $this->assertSame(['Assigned', 'Public'], $titles);
        $this->assertEqualsCanonicalizing($titlesInTable, $titles);
        $this->assertCount($expectedButtons, $page->querySelectorAll(self::ASSIGN_BUTTON));
    }

    /**
     * @param list<string>     $expectedStepButtons
     * @param non-empty-string $expectedAssignText
     */
    #[Test]
    #[TestWith([TeamUserRole::Member, 0, ['Invite'], 'A moderator assigns a route'])]
    #[TestWith([TeamUserRole::Collaborator, 1, ['Invite', 'Add routes'], 'A moderator assigns a route'])]
    #[TestWith([TeamUserRole::Moderator, 1, ['Invite', 'Add routes'], 'Once there is a route, choose here'])]
    #[TestWith([TeamUserRole::Admin, 1, ['Invite', 'Add routes'], 'Once there is a route, choose here'])]
    public function edit_givenNoRoutes_returnsWhatThisRoleCanDoNext(
        TeamUserRole $role,
        int          $expectedButtons,
        array        $expectedStepButtons,
        string       $expectedAssignText,
    ): void {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $withoutRoutes = $this->getPage();
        $this->createRoute(0);
        $withoutDungeonRoutes = $this->getPage(['dungeon' => $this->dungeon(1)->slug]);

        // Assert
        $this->assertSame('This team has no routes yet', $this->text($withoutRoutes, '#team_overview h2'));
        $this->assertCount(3, $withoutRoutes->querySelectorAll('.team_next_steps > li'));
        $this->assertSame($expectedStepButtons, $this->texts($withoutRoutes, '.team_next_steps button'));
        $this->assertStringStartsWith($expectedAssignText, $this->text($withoutRoutes, '.team_next_steps > li:last-child p'));
        $this->assertCount($expectedButtons, $withoutRoutes->querySelectorAll(self::ADD_ROUTES_BUTTON));
        $this->assertNotNull($withoutRoutes->querySelector('#team_all_routes[hidden]'));
        $this->assertNotNull($withoutRoutes->querySelector('#team_no_routes:not([hidden])'));
        $this->assertCount($expectedButtons, $withoutRoutes->querySelectorAll('#team_no_routes button'));
        $this->assertNotNull($withoutDungeonRoutes->querySelector('#team_all_routes:not([hidden])'));
        $this->assertNotNull($withoutDungeonRoutes->querySelector('#team_no_routes[hidden]'));
        $this->assertSame(
            sprintf('No routes for %s yet', __($this->dungeon(1)->name)),
            $this->text($withoutDungeonRoutes, '#team_overview .hero_title'),
        );
        $this->assertCount($expectedButtons, $withoutDungeonRoutes->querySelectorAll(self::ADD_ROUTES_BUTTON));
    }

    /**
     * @param list<non-empty-string> $expectedIntroduction
     */
    #[Test]
    #[TestWith([TeamUserRole::Member, ['Your team has no assigned routes yet', 'Once a moderator assigns', 'Who can assign them: '], 0])]
    #[TestWith([TeamUserRole::Collaborator, ['Your team has no assigned routes yet', 'Once a moderator assigns', 'Who can assign them: '], 0])]
    #[TestWith([TeamUserRole::Moderator, ['Choose the routes your team runs', 'Assign a route', 'Tags, route publishing'], 1])]
    public function edit_givenNoAssignedRouteAtAll_returnsTheIntroductionForThisRoleAndNoLevels(
        TeamUserRole $role,
        array        $expectedIntroduction,
        int          $expectedAssignButtons,
    ): void {
        // Arrange
        $this->createRoute(0);
        $moderator = $this->createTeamUser($this->team, TeamUserRole::Moderator);
        $admin     = $this->createTeamUser($this->team, TeamUserRole::Admin);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page = $this->getPage();

        // Assert
        $introduction = $this->texts($page, '.team_overview_start > *');
        $this->assertCount(count($expectedIntroduction), $introduction);
        foreach ($expectedIntroduction as $index => $expectedStart) {
            $this->assertStringStartsWith($expectedStart, $introduction[$index]);
        }
        if ($role !== TeamUserRole::Moderator) {
            $this->assertSame(sprintf('Who can assign them: %s, %s', $admin->name, $moderator->name), $introduction[2]);
        }
        $this->assertCount(0, $page->querySelectorAll('.team_overview_level'));
        $this->assertCount(0, $page->querySelectorAll('#team_overview .team_overview_lineups'));
        $this->assertCount(0, $page->querySelectorAll('#team_overview .hero_title'));
        $this->assertCount(1, $page->querySelectorAll('#team_overview_answer .leaderboard_title'));
        $this->assertCount($expectedAssignButtons, $page->querySelectorAll('#team_overview ' . self::ASSIGN_BUTTON));
        $this->assertSame(
            [__($this->dungeon(0)->name), sprintf('%s no routes', __($this->dungeon(1)->name))],
            array_slice($this->texts($page, '.team_overview_dungeon'), 0, 2),
        );
        $this->assertCount(1, $page->querySelectorAll('.team_overview_dungeon.has_routes'));
    }

    #[Test]
    public function edit_givenManyModerators_returnsTheIntroductionWithoutTheirNames(): void
    {
        // Arrange
        $this->createRoute(0);
        for ($i = 0; $i < 5; $i++) {
            $this->createTeamUser($this->team, TeamUserRole::Moderator);
        }
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $withFive = $this->getPage();
        $this->createTeamUser($this->team, TeamUserRole::Admin);
        $withSix = $this->getPage();

        // Assert
        $this->assertCount(1, $withFive->querySelectorAll('.team_overview_start_note'));
        $this->assertCount(1, $withSix->querySelectorAll('.team_overview_start'));
        $this->assertCount(0, $withSix->querySelectorAll('.team_overview_start_note'));
    }

    #[Test]
    public function edit_givenLineupsButNoAssignedRoute_returnsTheLineupsWithTheIntroduction(): void
    {
        // Arrange
        $this->createRoute(0);
        $this->createLineup();
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertCount(1, $page->querySelectorAll('.team_overview_start'));
        $this->assertCount(1, $page->querySelectorAll('#team_overview .team_overview_only_lineup'));
        $this->assertCount(1, $page->querySelectorAll('#team_overview_new_lineup'));
    }

    #[Test]
    public function view_givenFirstRouteAssigned_returnsThatRouteForTheSameAddress(): void
    {
        // Arrange
        $dungeonRoute = $this->createRoute(0, ['title' => 'The first one']);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));
        $url = (string)$this->getPage()->querySelector('.team_overview_content')?->getAttribute('data-url');
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */

        // Act
        $before = $this->getOverview($query);
        $cookie = $before->getCookie(sprintf('team_overview_%d', $this->team->id));
        $this->assign($dungeonRoute, 10, 14);
        $after = HTMLDocument::createFromString(
            (string)$this->withCookie((string)$cookie?->getName(), (string)$cookie?->getValue())->getOverview($query)->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        // Assert
        $this->assertNotNull($cookie);
        $this->assertSame(['dungeon' => $this->dungeon(0)->slug], $query);
        $this->assertStringContainsString('team_overview_start', (string)$before->getContent());
        $this->assertCount(0, $after->querySelectorAll('.team_overview_start'));
        $this->assertSame('10 route assigned', $this->text($after, '.team_overview_level[aria-current]'));
        $this->assertSame('The first one', $this->text($after, '#team_overview_answer .hero_title'));
    }

    #[Test]
    public function edit_givenAssignedRoutes_returnsMarksThatDoNotDependOnColour(): void
    {
        // Arrange
        $this->assign($this->createRoute(0), 3, 4);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertSame(['3 route assigned', '4 route assigned', '5'], array_slice($this->texts($page, '.team_overview_level'), 1, 3));
        $this->assertCount(2, $page->querySelectorAll('.team_overview_level .team_overview_check'));
        $dungeons = $this->texts($page, '.team_overview_dungeon');
        $this->assertSame(__($this->dungeon(0)->name), $dungeons[0]);
        $this->assertSame(sprintf('%s no route assigned', __($this->dungeon(1)->name)), $dungeons[1]);
        $this->assertCount(1, $page->querySelectorAll('.team_overview_dungeon .team_overview_check'));
    }

    #[Test]
    #[TestWith([null, Response::HTTP_FORBIDDEN])]
    #[TestWith([TeamUserRole::Member, Response::HTTP_OK])]
    public function view_givenRole_returnsExpectedStatus(?TeamUserRole $role, int $expectedStatus): void
    {
        // Arrange
        $this->assign($this->createRoute(0, ['title' => 'Only for the team']), 2, 10);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $response = $this->getOverview();

        // Assert
        $response->assertStatus($expectedStatus);
        $this->assertSame($expectedStatus === Response::HTTP_OK, str_contains((string)$response->getContent(), 'Only for the team'));
    }

    #[Test]
    public function view_givenGuest_returnsUnauthorized(): void
    {
        // Act & Assert
        $this->getOverview()->assertUnauthorized();
    }

    #[Test]
    public function view_givenChoice_returnsItAgainOnThePageOfThisTeamOnly(): void
    {
        // Arrange
        $this->createLineup();
        $lineup = $this->createLineup();
        $this->assign($this->createRoute(0), 2, 10);
        $user = $this->createTeamUser($this->team, TeamUserRole::Member);
        $this->actingAs($user);

        // Act
        $response = $this->getOverview(['lineup' => $lineup->id, 'dungeon' => $this->dungeon(1)->slug, 'level' => 9]);
        $cookie   = $response->getCookie(TeamEditFormRequest::getOverviewCookieName($this->team));
        $page     = $this->withCookie((string)$cookie?->getName(), (string)$cookie?->getValue())->getPage();

        // Assert
        $this->assertSame(
            ['lineup' => (string)$lineup->id, 'dungeon' => $this->dungeon(1)->slug, 'level' => 9],
            json_decode((string)$cookie?->getValue(), true),
        );
        $this->assertSame([$lineup->name, sprintf('%s no route assigned', __($this->dungeon(1)->name)), '9'], $this->texts($page, '#team_overview [aria-current]'));
        $this->assertNotSame($cookie?->getName(), TeamEditFormRequest::getOverviewCookieName($this->createTeam()));
    }

    #[Test]
    public function edit_givenPastedLink_returnsNoCookieThatReplacesTheRememberedChoice(): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Member));

        // Act
        $response = $this->get(route('team.edit', ['team' => $this->team, 'dungeon' => $this->dungeon(1)->slug]));

        // Assert
        $response->assertOk();
        $response->assertCookieMissing(TeamEditFormRequest::getOverviewCookieName($this->team));
        $this->getOverview()->assertCookie(TeamEditFormRequest::getOverviewCookieName($this->team));
    }

    #[Test]
    #[TestWith([TeamUserRole::Member, false])]
    #[TestWith([TeamUserRole::Collaborator, false])]
    #[TestWith([TeamUserRole::Moderator, true])]
    public function edit_givenAssignedRouteFromAnEarlierSeason_returnsItMarkedAndLetsModeratorsContinueIt(TeamUserRole $role, bool $canContinue): void
    {
        // Arrange
        $earlierSeason = $this->createSeason([], [$this->dungeon(0)->id]);
        $assignedRoute = $this->assign($this->createRoute(0, ['title' => 'From before', 'season_id' => $earlierSeason->id]), 4, 5);
        $this->assign($this->createRoute(1), 4, 5);
        $this->actingAs($this->createTeamUser($this->team, $role));

        // Act
        $page = $this->getPage();

        // Assert
        $madeFor = sprintf('Made for %s', __($earlierSeason->name_long));
        $this->assertStringContainsString('From before', $this->text($page, '#team_overview_answer'));
        $this->assertSame([$madeFor, $madeFor], $this->texts($page, '#team_overview .team_overview_earlier_season'));
        $this->assertCount(1, $page->querySelectorAll('.team_overview_dungeon.outdated:not(.assigned)'));
        $this->assertCount(1, $page->querySelectorAll('.team_overview_dungeon.assigned:not(.outdated)'));
        $this->assertCount(2, $page->querySelectorAll('.team_overview_level.outdated .fa-history'));
        $this->assertCount(0, $page->querySelectorAll('.team_overview_level.assigned'));
        $this->assertSame(
            $canContinue ? [(string)$assignedRoute->id, (string)$assignedRoute->id] : [],
            array_map(
                static fn(Element $button): ?string => $button->getAttribute('data-assigned-route-id'),
                iterator_to_array($page->querySelectorAll('#team_overview .team_overview_continue'), false),
            ),
        );
    }

    #[Test]
    public function edit_givenSomebodyElsesUnpublishedCopy_returnsTheReasonInsteadOfTheButton(): void
    {
        // Arrange
        $earlierSeason = $this->createSeason([], [$this->dungeon(0)->id]);
        $dungeonRoute  = $this->createRoute(0, ['season_id' => $earlierSeason->id]);
        $this->assign($dungeonRoute, 4, 5);
        $this->createRoute(0, [
            'title'              => 'Not finished',
            'season_id'          => $this->season->id,
            'clone_of'           => $dungeonRoute->public_key,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $this->actingAs($this->createTeamUser($this->team, TeamUserRole::Moderator));

        // Act
        $page = $this->getPage();

        // Assert
        $this->assertSame(
            __('view_team.overview.continue_waiting_for_author', ['season' => __($this->season->name_long)]),
            $this->text($page, '#team_overview_answer .team_overview_continuation'),
        );
        $this->assertCount(0, $page->querySelectorAll('#team_overview .team_overview_continue'));
        $this->assertStringNotContainsString('Not finished', $this->text($page, '#team_overview'));
    }

    #[Test]
    #[TestWith([TeamUserRole::Member])]
    #[TestWith([TeamUserRole::Moderator])]
    public function view_givenMoreRoutesAndDungeons_returnsThemWithTheSameNumberOfQueries(TeamUserRole $role): void
    {
        // Arrange
        $this->actingAs($this->createTeamUser($this->team, $role));
        $this->createLineup(withSlot: true);
        $this->createLineup(withSlot: true);
        $earlierSeason = $this->createSeason([], $this->dungeons->pluck('id')->all());
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(0, $earlierSeason), 2, 3);
        $this->createRouteWithOwnAuthorAndMappingVersion(0);
        // Fills what is cached between requests
        $this->getOverview()->assertOk();

        // Act
        $queryCount = $this->countQueries(fn(): TestResponse => $this->getOverview());
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(0), 4, 5);
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(0, $earlierSeason), 6, 7);
        $this->createRouteWithOwnAuthorAndMappingVersion(0);
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(1), 2, 5);
        $this->assign($this->createRouteWithOwnAuthorAndMappingVersion(2), 2, 5);
        $this->createLineup(withSlot: true);
        $response       = null;
        $moreQueryCount = $this->countQueries(function () use (&$response): void {
            $response = $this->getOverview();
        });

        // Assert
        $page = HTMLDocument::createFromString((string)$response?->getContent(), LIBXML_NOERROR);
        $this->assertCount(5, $page->querySelectorAll('.leaderboard_row'));
        $this->assertCount(3, $page->querySelectorAll('.team_overview_dungeon.assigned'));
        $this->assertCount(2, $page->querySelectorAll('.leaderboard_row .team_overview_earlier_season'));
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

    /**
     * @param array<string, mixed> $query
     */
    private function getPage(array $query = []): HTMLDocument
    {
        $response = $this->get(route('team.edit', ['team' => $this->team, ...$query]));
        $response->assertOk();

        return HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @param  array<string, mixed>                                     $query
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function getOverview(array $query = []): TestResponse
    {
        return $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('ajax.team.overview', ['team' => $this->team, ...$query]));
    }

    private function follow(HTMLDocument $page, string $selector): HTMLDocument
    {
        $response = $this->get((string)$page->querySelector($selector)?->getAttribute('href'));
        $response->assertOk();

        return HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
    }

    private function text(HTMLDocument $page, string $selector): string
    {
        return $this->texts($page, $selector)[0] ?? '';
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
        return $this->dungeons->values()->get($index) ?? self::fail('The season has too few dungeons');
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
