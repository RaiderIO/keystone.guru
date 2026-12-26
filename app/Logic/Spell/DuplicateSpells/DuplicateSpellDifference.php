<?php

namespace App\Logic\Spell\DuplicateSpells;

/**
 * Something a visitor can read about a spell that another spell of the same name does not say.
 */
enum DuplicateSpellDifference: string
{
    case Ability            = 'ability';
    case Description        = 'description';
    case School             = 'school';
    case DispelType         = 'dispel_type';
    case Mechanic           = 'mechanic';
    case Characteristic     = 'characteristic';
    case CastTime           = 'cast_time';
    case Cooldown           = 'cooldown';
    case Duration           = 'duration';
    case MissTypes          = 'miss_types';
    case Counters           = 'counters';
    case BypassedImmunities = 'bypassed_immunities';
    case Aura               = 'aura';
    case Debuff             = 'debuff';

    public function isCombatLogFlag(): bool
    {
        return match ($this) {
            self::MissTypes, self::Counters, self::BypassedImmunities, self::Aura, self::Debuff => true,
            default                                                                             => false,
        };
    }
}
