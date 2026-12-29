<?php

namespace Tests\Feature\App\Service\Team;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Team\TeamLineupServiceInterface;
use App\Service\Team\TeamMemberServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * What a team agreed on follows its routes, members, lineups and the team itself, whichever way those go. Every test
 * keeps a second route, lineup or member around that has to survive.
 */
#[Group('Team')]
#[Group('TeamAgreedRoute')]
final class TeamAgreedRouteCleanUpTest extends PublicTestCase
{
    use CreatesTeam;

    private Team $team;

    private User $admin;

    private User $member;

    private TeamLineup $lineup;

    private DungeonRoute $memberRoute;

    private DungeonRoute $adminRoute;

    private TeamAgreedRoute $memberAgreedRoute;

    private TeamAgreedRoute $adminAgreedRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team   = $this->createTeam();
        $this->admin  = $this->createTeamUser($this->team, TeamUserRole::Admin);
        $this->member = $this->createTeamUser($this->team, TeamUserRole::Collaborator);

        $this->lineup = TeamLineup::factory()->create(['team_id' => $this->team->id]);
        TeamLineupSlot::factory()->create([
            'team_lineup_id' => $this->lineup->id,
            'user_id'        => $this->member->id,
        ]);
        TeamLineupSlot::factory()->create([
            'team_lineup_id' => $this->lineup->id,
            'position'       => 2,
            'user_id'        => $this->admin->id,
        ]);

        $dungeonId         = $this->dungeonIds()[0];
        $this->memberRoute = $this->createTeamDungeonRoute($this->team, $dungeonId, ['author_id' => $this->member->id]);
        $this->adminRoute  = $this->createTeamDungeonRoute($this->team, $dungeonId, ['author_id' => $this->admin->id]);

        $this->memberAgreedRoute = TeamAgreedRoute::factory()->forDungeonRoute($this->memberRoute)->create([
            'team_lineup_id' => $this->lineup->id,
        ]);
        $this->adminAgreedRoute = TeamAgreedRoute::factory()->forDungeonRoute($this->adminRoute)->create();
    }

    #[Test]
    public function removeRoute_givenAgreedRoute_returnsItNoLongerAgreedOn(): void
    {
        // Act
        $this->team->removeRoute($this->memberRoute);

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
    }

    #[Test]
    public function save_givenRouteMovedToAnotherTeam_returnsItNoLongerAgreedOn(): void
    {
        // Act
        $this->memberRoute->forceFill(['team_id' => $this->createTeam()->id])->save();

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
    }

    #[Test]
    public function save_givenRouteChangedToAnotherDungeon_returnsItNoLongerAgreedOn(): void
    {
        // Act
        $this->memberRoute->forceFill(['dungeon_id' => $this->dungeonIds()[1]])->save();

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
    }

    #[Test]
    public function save_givenRouteThatStaysInTheTeam_returnsItStillAgreedOn(): void
    {
        // Act
        $this->memberRoute->update(['title' => 'Another title']);

        // Assert
        $this->assertNotNull($this->memberAgreedRoute->fresh());
    }

    #[Test]
    public function delete_givenAgreedRoute_returnsItNoLongerAgreedOn(): void
    {
        // Act
        $this->memberRoute->delete();

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
    }

    #[Test]
    public function removeMember_givenMemberWithARouteAndASlot_returnsBothClearedAndTheLineupKept(): void
    {
        // Arrange
        $otherTeam   = $this->createTeam();
        $otherLineup = TeamLineup::factory()->create(['team_id' => $otherTeam->id]);
        $otherSlot   = TeamLineupSlot::factory()->create([
            'team_lineup_id' => $otherLineup->id,
            'user_id'        => $this->member->id,
        ]);

        // Act
        app(TeamMemberServiceInterface::class)->removeMember($this->admin, $this->team, $this->member);

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
        $this->assertSame([1 => null, 2 => $this->admin->id], $this->slotUserIds());
        $this->assertSame($this->member->id, $otherSlot->fresh()?->user_id, 'A lineup of another team is not touched');
    }

    #[Test]
    public function delete_givenAccountOfAMember_returnsTheirRouteAndSlotCleared(): void
    {
        // Act
        $this->member->delete();

        // Assert
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
        $this->assertSame([1 => null, 2 => $this->admin->id], $this->slotUserIds());
    }

    #[Test]
    public function delete_givenLineup_returnsItsSlotsAndAgreedRoutesGoneAndTheDefaultKept(): void
    {
        // Act
        app(TeamLineupServiceInterface::class)->delete($this->team, $this->lineup);

        // Assert
        $this->assertNull($this->lineup->fresh());
        $this->assertSame([], $this->slotUserIds());
        $this->assertOnlyTheAdminsRouteIsAgreedOn();
    }

    #[Test]
    public function delete_givenTeam_returnsEverythingOfThatTeamGone(): void
    {
        // Arrange
        $otherTeam   = $this->createTeam();
        $otherLineup = TeamLineup::factory()->create(['team_id' => $otherTeam->id]);
        TeamLineupSlot::factory()->create(['team_lineup_id' => $otherLineup->id]);
        $otherRoute       = $this->createTeamDungeonRoute($otherTeam, $this->dungeonIds()[0]);
        $otherAgreedRoute = TeamAgreedRoute::factory()->forDungeonRoute($otherRoute)->create();

        // Act
        $this->team->delete();

        // Assert
        $this->assertSame(0, TeamAgreedRoute::query()->where('team_id', $this->team->id)->count());
        $this->assertSame(0, TeamLineup::query()->where('team_id', $this->team->id)->count());
        $this->assertSame([], $this->slotUserIds());
        $this->assertNotNull($otherAgreedRoute->fresh());
        $this->assertSame(1, $otherLineup->fresh()?->slots()->count());
    }

    private function assertOnlyTheAdminsRouteIsAgreedOn(): void
    {
        $this->assertSame(
            [$this->adminAgreedRoute->id],
            TeamAgreedRoute::query()
                ->whereKey([$this->memberAgreedRoute->id, $this->adminAgreedRoute->id])
                ->pluck('id')
                ->all(),
        );
    }

    /**
     * @return array<int, int|null> By position
     */
    private function slotUserIds(): array
    {
        return TeamLineupSlot::query()
            ->where('team_lineup_id', $this->lineup->id)
            ->orderBy('position')
            ->pluck('user_id', 'position')
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function dungeonIds(): array
    {
        return Dungeon::query()->where('active', true)->whereNotNull('challenge_mode_id')->orderBy('id')->limit(2)->pluck('id')->all();
    }
}
