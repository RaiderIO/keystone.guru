<?php

namespace App\Service\Team;

use App\Models\CharacterClassSpecialization;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Repositories\Interfaces\Team\TeamLineupRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Repositories\Interfaces\TeamUserRepositoryInterface;
use App\Service\Team\Dtos\TeamLineupSlotAssignment;
use App\Service\Team\Dtos\TeamLineupWithCopiedRoutes;
use App\Service\Team\Enums\TeamLineupSlotRefusal;
use App\Service\Team\Exceptions\TeamLineupLimitReachedException;
use App\Service\Team\Exceptions\TeamLineupOrderOutdatedException;
use App\Service\Team\Exceptions\TeamLineupOutdatedException;
use App\Service\Team\Exceptions\TeamLineupRefusedException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TeamLineupService implements TeamLineupServiceInterface
{
    public function __construct(
        private readonly TeamAssignedRouteServiceInterface $teamAssignedRouteService,
        private readonly TeamRepositoryInterface           $teamRepository,
        private readonly TeamUserRepositoryInterface       $teamUserRepository,
        private readonly TeamLineupRepositoryInterface     $teamLineupRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getLineups(Team $team): Collection
    {
        return $this->teamLineupRepository->getByTeamId($team->id);
    }

    /**
     * {@inheritDoc}
     */
    public function getLineupsWithAssignedRouteCounts(Team $team): Collection
    {
        return $this->teamLineupRepository->getByTeamIdWithAssignedRouteCounts($team->id);
    }

    /**
     * {@inheritDoc}
     */
    public function getSlotRefusals(Team $team, array $slots): array
    {
        $specializations = CharacterClassSpecialization::query()
            ->whereIn('id', array_map(static fn(TeamLineupSlotAssignment $slot): int => $slot->characterClassSpecializationId, $slots))
            ->get()
            ->keyBy('id');
        $memberUserIds = $this->teamUserRepository->getUserIdsByTeamId($team->id);

        $result  = [];
        $hasTank = false;
        $userIds = [];
        foreach ($slots as $slot) {
            $hasTank = $hasTank || $slot->isTank();
            $refusal = $this->getSlotRefusal($slot, $specializations->get($slot->characterClassSpecializationId), $memberUserIds, $userIds);

            if ($refusal !== null) {
                $result[$slot->position] = $refusal;
            }

            if ($slot->userId !== null) {
                $userIds[] = $slot->userId;
            }
        }

        if (!$hasTank) {
            $result[TeamLineupSlot::POSITION_TANK] = TeamLineupSlotRefusal::TankMissing;
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function create(Team $team, string $name, array $slots): TeamLineup
    {
        return DB::transaction(function () use ($team, $name, $slots): TeamLineup {
            $this->lockTeamForSlots($team, $slots);

            if ($team->lineups()->count() >= TeamLineup::MAX_PER_TEAM) {
                throw new TeamLineupLimitReachedException();
            }

            $lineup = $this->teamLineupRepository->create([
                'team_id'  => $team->id,
                'name'     => $name,
                'position' => $this->teamLineupRepository->getMaxPosition($team->id) + 1,
            ]);
            $this->createSlots($lineup, $slots);

            return $lineup;
        }, 3);
    }

    /**
     * {@inheritDoc}
     */
    public function createWithRoutesOf(Team $team, string $name, array $slots, TeamLineup $source, ?Season $season): TeamLineupWithCopiedRoutes
    {
        return DB::transaction(function () use ($team, $name, $slots, $source, $season): TeamLineupWithCopiedRoutes {
            $lineup = $this->create($team, $name, $slots);

            return new TeamLineupWithCopiedRoutes(
                $lineup,
                $this->teamAssignedRouteService->copyToLineup($team, $source, $lineup, $season),
            );
        }, 3);
    }

    /**
     * {@inheritDoc}
     */
    public function update(Team $team, TeamLineup $lineup, string $name, array $slots, ?string $version = null): TeamLineup
    {
        return DB::transaction(function () use ($team, $lineup, $name, $slots, $version): TeamLineup {
            $this->lockTeamForSlots($team, $slots);

            $lockedLineup = $this->teamLineupRepository->findByTeamIdForUpdate($team->id, $lineup->id) ??
                throw (new ModelNotFoundException())->setModel(TeamLineup::class, $lineup->id);

            if ($version !== null && $version !== $lockedLineup->getVersion()) {
                throw new TeamLineupOutdatedException();
            }

            $lockedLineup->unsetRelation('slots');
            $lockedLineup->update(['name' => $name]);
            $lockedLineup->slots()->delete();
            $this->createSlots($lockedLineup, $slots);

            return $lockedLineup;
        }, 3);
    }

    /**
     * {@inheritDoc}
     */
    public function reorder(Team $team, array $lineupIds): void
    {
        DB::transaction(function () use ($team, $lineupIds): void {
            // No lineup is added, deleted or moved by somebody else until the whole order is stored
            $this->teamRepository->lockForUpdate($team);

            $currentIds = $this->teamLineupRepository->getByTeamId($team->id)->pluck('id')->sort()->values()->all();
            if ($currentIds !== collect($lineupIds)->sort()->values()->all()) {
                throw new TeamLineupOrderOutdatedException();
            }

            foreach (array_values($lineupIds) as $index => $lineupId) {
                $this->teamLineupRepository->updatePosition($lineupId, $index + 1);
            }
        }, 3);
    }

    /**
     * {@inheritDoc}
     */
    public function delete(Team $team, TeamLineup $lineup): void
    {
        DB::transaction(function () use ($team, $lineup): void {
            // Nobody can assign a route for this lineup until it is gone
            $this->teamRepository->lockForUpdate($team);

            $this->teamLineupRepository->findByTeamIdForUpdate($team->id, $lineup->id)?->delete();
        }, 3);
    }

    /**
     * Holds the team and its memberships until the transaction ends, so that what the slots were checked against still
     * holds once they are written.
     *
     * @param array<int, TeamLineupSlotAssignment> $slots
     *
     * @throws TeamLineupRefusedException
     * @throws ModelNotFoundException<Team>
     */
    private function lockTeamForSlots(Team $team, array $slots): void
    {
        $this->teamRepository->lockForUpdate($team);
        $this->teamUserRepository->lockByTeamId($team->id);

        $this->teamRepository->findOrFail($team->id);

        foreach ($this->getSlotRefusals($team, $slots) as $position => $refusal) {
            throw new TeamLineupRefusedException($position, $refusal);
        }
    }

    /**
     * @param array<int, TeamLineupSlotAssignment> $slots
     */
    private function createSlots(TeamLineup $lineup, array $slots): void
    {
        foreach ($slots as $slot) {
            $lineup->slots()->create([
                'position'                          => $slot->position,
                'character_class_id'                => $slot->characterClassId,
                'character_class_specialization_id' => $slot->characterClassSpecializationId,
                'user_id'                           => $slot->userId,
            ]);
        }
    }

    /**
     * @param array<int, int> $memberUserIds
     * @param array<int, int> $otherSlotUserIds
     */
    private function getSlotRefusal(
        TeamLineupSlotAssignment      $slot,
        ?CharacterClassSpecialization $specialization,
        array                         $memberUserIds,
        array                         $otherSlotUserIds,
    ): ?TeamLineupSlotRefusal {
        if ($specialization === null || $specialization->character_class_id !== $slot->characterClassId) {
            return TeamLineupSlotRefusal::SpecializationNotOfClass;
        }

        if ($slot->isTank() && !$specialization->isTank()) {
            return TeamLineupSlotRefusal::NotATankSpecialization;
        }

        if ($slot->userId === null) {
            return null;
        }

        if (!in_array($slot->userId, $memberUserIds, true)) {
            return TeamLineupSlotRefusal::UserNotInTeam;
        }

        return in_array($slot->userId, $otherSlotUserIds, true) ? TeamLineupSlotRefusal::UserInOtherSlot : null;
    }
}
