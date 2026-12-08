<?php

namespace App\Models\Enemies;

use App\Models\Affix;

/**
 * The seasonal effect an enemy has, e.g. Awakened for an Awakened enemy or Inspiring for an Inspiring enemy.
 */
enum EnemySeasonalType: string
{
    case Beguiling          = 'beguiling';
    case Awakened           = 'awakened';
    case Inspiring          = 'inspiring';
    case Tormented          = 'tormented';
    case Encrypted          = 'encrypted';
    case MdtPlaceholder     = 'mdt_placeholder';
    case Shrouded           = 'shrouded';
    case ShroudedZulGamux   = 'shrouded_zul_gamux';
    case NoShrouded         = 'no_shrouded';
    case RequiresActivation = 'requires_activation';

    /**
     * The Affix key a route needs for an enemy of this seasonal type to spawn, or null when it does not depend on one.
     */
    public function requiredAffix(): ?string
    {
        return match ($this) {
            self::Beguiling => Affix::AFFIX_BEGUILING,
            self::Awakened  => Affix::AFFIX_AWAKENED,
            self::Tormented => Affix::AFFIX_TORMENTED,
            self::Encrypted => Affix::AFFIX_ENCRYPTED,
            default         => null,
        };
    }
}
