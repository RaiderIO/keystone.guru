<?php

namespace Tests\Feature\App\Service\Team;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Team\Dtos\TeamLineupSlotAssignment;
use App\Service\Team\Enums\TeamLineupSlotRefusal;
use App\Service\Team\Exceptions\TeamLineupRefusedException;
use App\Service\Team\TeamLineupServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
#[Group('TeamLineup')]
final class TeamLineupServiceTest extends PublicTestCase
{
    use CreatesTeam;

    private const int GUARDIAN_DRUID = 104;

    private const int RESTORATION_DRUID = 105;

    private const int PROTECTION_PALADIN = 66;

    private TeamLineupServiceInterface $service;

    private Team $team;

    private User $member;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TeamLineupServiceInterface::class);
        $this->team    = $this->createTeam();
        $this->member  = $this->createTeamUser($this->team, TeamUserRole::Member);
    }

    #[Test]
    public function create_givenOnlyATank_returnsALineupWithThatSlot(): void
    {
        // Act
        $lineup = $this->service->create($this->team, 'Guardian Druid', [
            $this->slot(1, self::GUARDIAN_DRUID, $this->member),
        ]);

        // Assert
        $druid = $this->specialization(self::GUARDIAN_DRUID);
        $this->assertSame([$this->team->id, 'Guardian Druid'], [$lineup->team_id, $lineup->name]);
        $this->assertSame(
            [[1, $druid->character_class_id, $druid->id, $this->member->id]],
            $this->storedSlots($lineup),
        );
    }

    #[Test]
    public function update_givenOtherSlots_returnsTheOldOnesReplaced(): void
    {
        // Arrange
        $lineup = $this->service->create($this->team, 'Guardian Druid', [
            $this->slot(1, self::GUARDIAN_DRUID, $this->member),
            $this->slot(2, self::RESTORATION_DRUID),
        ]);

        // Act
        $this->service->update($this->team, $lineup, 'Protection Paladin', [
            $this->slot(1, self::PROTECTION_PALADIN),
            $this->slot(5, self::GUARDIAN_DRUID, $this->member),
        ]);

        // Assert
        $druid   = $this->specialization(self::GUARDIAN_DRUID);
        $paladin = $this->specialization(self::PROTECTION_PALADIN);
        $this->assertSame('Protection Paladin', $lineup->fresh()?->name);
        $this->assertSame([
            [1, $paladin->character_class_id, $paladin->id, null],
            [5, $druid->character_class_id, $druid->id, $this->member->id],
        ], $this->storedSlots($lineup));
    }

    #[Test]
    public function update_givenLineupOfAnotherTeam_throwsModelNotFound(): void
    {
        // Arrange
        $lineup = TeamLineup::factory()->create(['team_id' => $this->createTeam()->id, 'name' => 'Not yours']);

        // Assert
        $this->expectException(ModelNotFoundException::class);

        // Act
        $this->service->update($this->team, $lineup, 'Mine', [$this->slot(1, self::GUARDIAN_DRUID)]);
    }

    #[Test]
    public function create_givenAUserWhoIsNotInTheTeam_throwsRefusalAndStoresNothing(): void
    {
        // Arrange
        $outsider = $this->createTeamUser($this->team, null);
        $actual   = null;

        // Act
        try {
            $this->service->create($this->team, 'Guardian Druid', [$this->slot(1, self::GUARDIAN_DRUID, $outsider)]);
        } catch (TeamLineupRefusedException $exception) {
            $actual = [$exception->position, $exception->refusal];
        }

        // Assert
        $this->assertSame([1, TeamLineupSlotRefusal::UserNotInTeam], $actual);
        $this->assertSame(0, $this->team->lineups()->count());
    }

    #[Test]
    public function getSlotRefusals_givenValidSlots_returnsNone(): void
    {
        // Act & Assert
        $this->assertSame([], $this->service->getSlotRefusals($this->team, [
            $this->slot(1, self::GUARDIAN_DRUID, $this->member),
            $this->slot(3, self::RESTORATION_DRUID),
        ]));
    }

    #[Test]
    public function getSlotRefusals_givenNoTank_returnsTankMissing(): void
    {
        // Act & Assert
        $this->assertSame(
            [1 => TeamLineupSlotRefusal::TankMissing],
            $this->service->getSlotRefusals($this->team, [$this->slot(2, self::GUARDIAN_DRUID)]),
        );
    }

    #[Test]
    public function getSlotRefusals_givenAHealerAsTank_returnsNotATankSpecialization(): void
    {
        // Act & Assert
        $this->assertSame(
            [1 => TeamLineupSlotRefusal::NotATankSpecialization],
            $this->service->getSlotRefusals($this->team, [$this->slot(1, self::RESTORATION_DRUID)]),
        );
    }

    #[Test]
    public function getSlotRefusals_givenASpecializationOfAnotherClass_returnsSpecializationNotOfClass(): void
    {
        // Arrange
        $druid = $this->specialization(self::GUARDIAN_DRUID);
        $slot  = new TeamLineupSlotAssignment(
            1,
            CharacterClass::query()->whereKeyNot($druid->character_class_id)->firstOrFail()->id,
            $druid->id,
        );

        // Act & Assert
        $this->assertSame(
            [1 => TeamLineupSlotRefusal::SpecializationNotOfClass],
            $this->service->getSlotRefusals($this->team, [$slot]),
        );
    }

    #[Test]
    public function getSlotRefusals_givenOneMemberInTwoSlots_returnsUserInOtherSlotForTheSecond(): void
    {
        // Act & Assert
        $this->assertSame(
            [4 => TeamLineupSlotRefusal::UserInOtherSlot],
            $this->service->getSlotRefusals($this->team, [
                $this->slot(1, self::GUARDIAN_DRUID, $this->member),
                $this->slot(4, self::RESTORATION_DRUID, $this->member),
            ]),
        );
    }

    #[Test]
    public function getLineups_givenLineupsOfTwoTeams_returnsOnlyThisTeams(): void
    {
        // Arrange
        $first  = $this->service->create($this->team, 'First', [$this->slot(1, self::GUARDIAN_DRUID, $this->member)]);
        $second = $this->service->create($this->team, 'Second', [$this->slot(1, self::PROTECTION_PALADIN)]);
        TeamLineup::factory()->create(['team_id' => $this->createTeam()->id]);

        // Act
        $lineups = $this->service->getLineups($this->team);

        // Assert
        $this->assertSame([$first->id, $second->id], $lineups->pluck('id')->all());
        // Lazy loading throws on models that came out of a query together
        $this->assertSame([$this->member->name, null], $lineups->map(static fn(TeamLineup $lineup): ?string => $lineup->slots->first()?->user?->name)->all());
    }

    private function slot(int $position, int $specializationId, ?User $user = null): TeamLineupSlotAssignment
    {
        $specialization = $this->specialization($specializationId);

        return new TeamLineupSlotAssignment($position, $specialization->character_class_id, $specialization->id, $user?->id);
    }

    private function specialization(int $specializationId): CharacterClassSpecialization
    {
        return CharacterClassSpecialization::query()->where('specialization_id', $specializationId)->firstOrFail();
    }

    /**
     * @return array<int, array{0: int, 1: int, 2: int, 3: int|null}>
     */
    private function storedSlots(TeamLineup $lineup): array
    {
        return $lineup->slots()->get()->map(static fn(TeamLineupSlot $slot): array => [
            $slot->position,
            $slot->character_class_id,
            $slot->character_class_specialization_id,
            $slot->user_id,
        ])->all();
    }
}
