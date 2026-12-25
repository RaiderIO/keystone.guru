<?php

namespace App\Logic\Spell\DuplicateSpells;

/**
 * Something a visitor can read about a spell that another spell of the same name does not say.
 */
enum DuplicateSpellDifference: string
{
    case Ability           = 'ability';
    case Description       = 'description';
    case School            = 'school';
    case DispelType        = 'dispel_type';
    case Mechanic          = 'mechanic';
    case Characteristic    = 'characteristic';
    case Cooldown          = 'cooldown';
    case Duration          = 'duration';
    case MissTypes         = 'miss_types';
    case Counters          = 'counters';
    case BypassedImmunities= 'bypassed_immunities';
    case Aura              = 'aura';
    case Debuff            = 'debuff';
}
