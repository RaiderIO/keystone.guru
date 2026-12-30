<?php

namespace App\Repositories\Database\AffixGroup;

use App\Models\AffixGroup\AffixGroupEaseTier;
use App\Models\AffixGroup\AffixGroupEaseTierPull;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\AffixGroup\AffixGroupEaseTierRepositoryInterface;
use Illuminate\Support\Collection;

class AffixGroupEaseTierRepository extends DatabaseRepository implements AffixGroupEaseTierRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(AffixGroupEaseTier::class);
    }

    public function findInPull(AffixGroupEaseTierPull $affixGroupEaseTierPull, int $affixGroupId, int $dungeonId): ?AffixGroupEaseTier
    {
        return $affixGroupEaseTierPull->affixGroupEaseTiers()
            ->where('affix_group_id', $affixGroupId)
            ->where('dungeon_id', $dungeonId)
            ->first();
    }

    public function getInPullByAffixGroupIds(AffixGroupEaseTierPull $affixGroupEaseTierPull, array $affixGroupIds): Collection
    {
        return $affixGroupEaseTierPull->affixGroupEaseTiers()
            ->whereIn('affix_group_id', $affixGroupIds)
            ->get();
    }
}
