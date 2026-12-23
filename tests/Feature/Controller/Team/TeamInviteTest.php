<?php

namespace Tests\Feature\Controller\Team;

use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamUserRole;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * The invitation, which everybody with the link can see.
 */
#[Group('Controller')]
#[Group('Team')]
final class TeamInviteTest extends PublicTestCase
{
    use CreatesTeam;

    #[Test]
    #[TestWith([true], 'guest')]
    #[TestWith([false], 'logged in, not in the team')]
    public function invite_givenSomebodyOutsideTheTeam_returnsNothingAboutMembersAndRoutesButTheirNumber(bool $isGuest): void
    {
        // Arrange
        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        self::assertNotNull($season);
        $team    = $this->createTeam();
        $members = [$this->createTeamUser($team, TeamUserRole::Admin), $this->createTeamUser($team, TeamUserRole::Member)];
        $dungeon = $season->dungeons()->where('active', true)->firstOrFail();
        $routes  = [
            $this->createTeamDungeonRoute($team, $dungeon->id, ['title' => 'Shared with the team', 'author_id' => $members[0]->id]),
            $this->createTeamDungeonRoute($team, $dungeon->id, ['title' => 'Shared with the world', 'author_id' => $members[1]->id, 'published_state_id' => PublishedState::ALL[PublishedState::WORLD]]),
            $this->createTeamDungeonRoute($team, $dungeon->id, ['title' => 'Still a secret', 'author_id' => $members[1]->id, 'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]),
        ];
        $lineup = TeamLineup::create(['team_id' => $team->id, 'name' => 'The secret lineup']);
        if (!$isGuest) {
            $this->actingAs($this->createTeamUser($team, null));
        }

        // Act
        $response = $this->get(route('team.invite', ['invitecode' => $team->invite_code]));

        // Assert
        $response->assertOk();
        $response->assertSeeText(sprintf('%s invites you to join', $team->name));
        $response->assertSeeText('2 members');
        // Not three: the number must not give away a route that is not shared
        $response->assertSeeText('2 routes');
        foreach ($members as $member) {
            $response->assertDontSee($member->name);
            $response->assertDontSee($member->public_key);
        }
        foreach ($routes as $route) {
            $response->assertDontSee($route->title);
            $response->assertDontSee($route->public_key);
        }
        $response->assertDontSee((string)$lineup->name);
        $response->assertDontSee($team->description);
        // What identifies the team on its own page is of no use to somebody who cannot open it
        $response->assertDontSee($team->public_key);
    }
}
