<?php

namespace App\Service\Team\Enums;

/**
 * Why a slot cannot be part of a lineup.
 */
enum TeamLineupSlotRefusal: string
{
    case TankMissing = 'tank_missing';

    case NotATankSpecialization = 'not_a_tank_specialization';

    case SpecializationNotOfClass = 'specialization_not_of_class';

    case UserNotInTeam = 'user_not_in_team';

    case UserInOtherSlot = 'user_in_other_slot';

    public function getMessage(): string
    {
        return __(sprintf('validation.custom.team_lineup.%s', $this->value));
    }
}
