<?php

namespace Tests\Feature\Controller\Team;

use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * The teams somebody is in, and what they see without one.
 */
#[Group('Controller')]
#[Group('Team')]
final class TeamListTest extends PublicTestCase
{
    use CreatesTeam;

    #[Test]
    public function get_givenTeams_returnsALinkToEachWithItsFacts(): void
    {
        // Arrange
        $team      = $this->createTeam();
        $user      = $this->createTeamUser($team, TeamUserRole::Collaborator);
        $emptyTeam = $this->createTeam();
        $emptyTeam->addMember($user, TeamUserRole::Admin);
        $otherTeam = $this->createTeam();
        $this->createTeamUser($team, TeamUserRole::Admin);
        $this->createTeamUser($otherTeam, TeamUserRole::Admin);
        $dungeonId = $this->getDungeonId();
        $this->createTeamDungeonRoute($team, $dungeonId, ['created_at' => Carbon::now()->subDays(9)]);
        $this->createTeamDungeonRoute($team, $dungeonId, ['created_at' => Carbon::now()->subDays(3)]);
        // The others in the team cannot open this one
        $this->createTeamDungeonRoute($team, $dungeonId, ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);

        // Act
        $page = $this->getPage($user);

        // Assert
        $this->assertSame('Collaborator 2 members 2 routes', $this->text($page, $this->rowSelector(route('team.edit', $team)) . ' .team_facts'));
        $this->assertSame('Newest route made 3 days ago', $this->text($page, $this->rowSelector(route('team.edit', $team)) . ' .team_list_newest'));
        $this->assertSame('Admin 1 member No routes yet', $this->text($page, $this->rowSelector(route('team.edit', $emptyTeam)) . ' .team_facts'));
        $this->assertNull($page->querySelector($this->rowSelector(route('team.edit', $emptyTeam)) . ' .team_list_newest'));
        $this->assertCount(2, $page->querySelectorAll('.team_list_row'));
        $this->assertNull($page->querySelector('#team_invite_link'));
    }

    #[Test]
    public function get_givenMoreTeams_returnsThemWithTheSameNumberOfQueries(): void
    {
        // Arrange
        $user = $this->createTeamUser($this->createTeam(), TeamUserRole::Member);
        $this->getPage($user);
        $queryCount = $this->countQueries($user, 1);
        foreach (range(1, 4) as $ignored) {
            $team = $this->createTeam();
            $team->addMember($user, TeamUserRole::Moderator);
            $this->createTeamUser($team, TeamUserRole::Admin);
            $this->createTeamDungeonRoute($team, $this->getDungeonId());
        }

        // Act
        $moreQueryCount = $this->countQueries($user, 5);

        // Assert
        $this->assertGreaterThan(0, $queryCount);
        $this->assertSame($queryCount, $moreQueryCount);
    }

    #[Test]
    public function get_givenNoTeam_returnsHowToCreateOrJoinOne(): void
    {
        // Arrange
        $user = $this->createTeamUser($this->createTeam(), null);

        // Act
        $page = $this->getPage($user);

        // Assert
        $this->assertCount(1, $page->querySelectorAll(sprintf('main a[href="%s"]', route('team.new'))));
        $this->assertNotNull($page->querySelector(sprintf('form[action="%s"] #team_invite_link', route('team.invite.open'))));
        $this->assertNull($page->querySelector('main table'));
        $this->assertNull($page->querySelector('.team_list'));
    }

    #[Test]
    #[TestWith(['%s'])]
    #[TestWith(['  https://keystone.guru/team/invite/%s?utm_source=discord '])]
    #[TestWith(['https://keystone.guru/team/invite/%s/accept'])]
    #[TestWith(['keystone.guru/team/invite/%s/#top'])]
    public function openInvite_givenInviteLink_redirectsToTheInvitation(string $link): void
    {
        // Arrange
        $team = $this->createTeam();
        $this->actingAs($this->createTeamUser($team, null));

        // Act
        $response = $this->post(route('team.invite.open'), ['invite_link' => sprintf($link, $team->invite_code)]);

        // Assert
        $response->assertRedirect(route('team.invite', ['invitecode' => $team->invite_code]));
    }

    /**
     * @param non-empty-string $expectedReason
     */
    #[Test]
    #[TestWith(['https://keystone.guru/team/invite/no-such-code', 'This invite link does not work.'])]
    #[TestWith(['', 'Paste the invite link first.'])]
    public function openInvite_givenNoWorkingLink_returnsToTheFormWithTheReasonAtTheField(string $link, string $expectedReason): void
    {
        // Arrange
        $user = $this->createTeamUser($this->createTeam(), null);
        $this->actingAs($user);

        // Act
        $response = $this->from(route('team.list'))->post(route('team.invite.open'), ['invite_link' => $link]);
        $page     = $this->getPage($user);

        // Assert
        $response->assertRedirect(route('team.list'));
        $this->assertStringStartsWith($expectedReason, $this->text($page, '#team_invite_link_error'));
        $this->assertSame('team_invite_link_error', $page->querySelector('#team_invite_link')?->getAttribute('aria-describedby'));
        $this->assertSame($link, (string)$page->querySelector('#team_invite_link')->getAttribute('value'));
        $this->assertNull($page->querySelector('main .alert-danger'));
    }

    #[Test]
    public function openInvite_givenArray_returnsToAnEmptyFieldWithAReason(): void
    {
        // Arrange
        $user = $this->createTeamUser($this->createTeam(), null);
        $this->actingAs($user);

        // Act
        $response = $this->from(route('team.list'))->post(route('team.invite.open'), ['invite_link' => ['x']]);
        $page     = $this->getPage($user);

        // Assert
        $response->assertRedirect(route('team.list'));
        $this->assertNotSame('', $this->text($page, '#team_invite_link_error'));
        $this->assertSame('', (string)$page->querySelector('#team_invite_link')?->getAttribute('value'));
    }

    #[Test]
    #[TestWith(['https://keystone.guru/team/invite/no-such-code', 1])]
    #[TestWith(['https://keystone.guru/team/invite/', 0])]
    #[TestWith(['https://keystone.guru/team/invite/ /', 0])]
    #[TestWith(['?x', 0])]
    public function openInvite_givenLinkWithoutCode_returnsNotFoundWithoutLookingItUp(string $link, int $expectedLookups): void
    {
        // Arrange
        $user = $this->createTeamUser($this->createTeam(), null);
        $this->actingAs($user);
        DB::flushQueryLog();
        DB::enableQueryLog();

        // Act
        try {
            $this->from(route('team.list'))->post(route('team.invite.open'), ['invite_link' => $link]);
            $lookups = array_filter(DB::getQueryLog(), static fn(array $query): bool => str_contains($query['query'], '`invite_code` = ?'));
        } finally {
            DB::disableQueryLog();
        }
        $page = $this->getPage($user);

        // Assert
        $this->assertCount($expectedLookups, $lookups);
        $this->assertStringStartsWith('This invite link does not work.', $this->text($page, '#team_invite_link_error'));
    }

    #[Test]
    public function openInvite_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->post(route('team.invite.open'), ['invite_link' => $this->createTeam()->invite_code]);

        // Assert
        $response->assertRedirect(route('login'));
    }

    private function getDungeonId(): int
    {
        return (int)Season::query()->latest('id')->firstOrFail()->dungeons()->where('active', true)->firstOrFail()->id;
    }

    private function rowSelector(string $url): string
    {
        return sprintf('.team_list_row[href="%s"]', $url);
    }

    private function countQueries(User $user, int $expectedTeamCount): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $page       = $this->getPage($user);
            $queryCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount($expectedTeamCount, $page->querySelectorAll('.team_list_row'));

        return $queryCount;
    }

    private function getPage(User $user): HTMLDocument
    {
        $response = $this->actingAs(User::query()->findOrFail($user->id))->get(route('team.list'));
        $response->assertOk();

        return HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
    }

    private function text(HTMLDocument $page, string $selector): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', (string)$page->querySelector($selector)?->textContent));
    }
}
