<?php

namespace App\Service\Team\Dtos;

use App\Models\Team\TeamLineupSlot;

/**
 * What a slot of a lineup is to hold.
 */
readonly class TeamLineupSlotAssignment
{
    /**
     * @param int      $position                       TeamLineupSlot::POSITION_TANK up to and including TeamLineupSlot::POSITION_LAST
     * @param int      $characterClassSpecializationId The id of our own row, not the Blizzard id
     * @param int|null $userId                         The team member who plays this slot, null to leave that open
     */
    public function __construct(
        public int  $position,
        public int  $characterClassId,
        public int  $characterClassSpecializationId,
        public ?int $userId = null,
    ) {
    }

    public function isTank(): bool
    {
        return $this->position === TeamLineupSlot::POSITION_TANK;
    }
}
