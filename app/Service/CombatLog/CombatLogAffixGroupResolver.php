<?php

namespace App\Service\CombatLog;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Service\Season\SeasonServiceInterface;

/**
 * The affix group a combat log's affixes are in, in the season active for its dungeon.
 */
class CombatLogAffixGroupResolver
{
    public function __construct(private readonly SeasonServiceInterface $seasonService)
    {
    }

    /**
     * @param int[]|null $affixIds
     */
    public function resolve(Dungeon $dungeon, ?array $affixIds): ?AffixGroup
    {
        if ($affixIds === null) {
            return null;
        }

        $season = $this->seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getDefaultRegion());
        if ($season === null) {
            return null;
        }

        /** @var AffixGroup|null */
        return AffixGroup::findMatchingAffixGroupsForAffixIds($season, collect($affixIds)->values())->first();
    }
}
