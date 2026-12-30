<?php

namespace App\Repositories\Database\AffixGroup;

use App\Models\AffixGroup\AffixGroup;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\AffixGroup\AffixGroupRepositoryInterface;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

class AffixGroupRepository extends DatabaseRepository implements AffixGroupRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(AffixGroup::class);
    }
    /**
     * @return Collection<int, AffixGroup>
     */
    public function getBySeasonId(int $id): Collection
    {
        return AffixGroup::where('season_id', $id)->get();
    }

    public function getAllWithAffixGroupCouplings(): Collection
    {
        return AffixGroup::without(['affixes'])
            // affixGroupCouplings() is an unordered HasMany - without this the nested order would be
            // whatever the database happens to return, making the mapping export non-deterministic.
            ->with(['affixGroupCouplings' => static fn(Relation $query) => $query->orderBy('id')])
            ->orderBy('id')
            ->get();
    }
}
