<?php

namespace App\Models\AffixGroup;

use App\Models\Expansion;
use App\Models\Season;
use App\Models\Traits\SeederModel;
use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property int      $id
 * @property int      $season_id
 * @property int      $expansion_id
 * @property int|null $seasonal_index
 * @property bool     $confirmed
 *
 * @property Season                                      $season
 * @property Expansion                                   $expansion
 * @property EloquentCollection<int, AffixGroupEaseTier> $easeTiers
 *
 * @mixin Eloquent
 */
class AffixGroup extends AffixGroupBase
{
    use SeederModel;
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'easeTiers' => 'easetiers',
    ];

    public $fillable = [
        'season_id',
        'expansion_id',
        'seasonal_index',
        'confirmed',
    ];

    protected function getAffixGroupCouplingsTableName(): string
    {
        return 'affix_group_couplings';
    }

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * @return BelongsTo<Expansion, $this>
     */
    public function expansion(): BelongsTo
    {
        return $this->belongsTo(Expansion::class);
    }

    /**
     * @return HasMany<AffixGroupEaseTier, $this>
     */
    public function easeTiers(): HasMany
    {
        return $this->hasMany(AffixGroupEaseTier::class);
    }

    /**
     * @param array<int, array{affix_id: int, key_level: int}> $couplings In display order.
     */
    public function syncAffixGroupCouplings(array $couplings): void
    {
        // Individually deleted so each coupling's cache is properly invalidated (a mass query delete
        // would bypass model events and leave stale cached results behind).
        foreach ($this->affixGroupCouplings()->get() as $affixGroupCoupling) {
            $affixGroupCoupling->delete();
        }

        foreach ($couplings as $coupling) {
            $this->affixGroupCouplings()->create($coupling);
        }
    }

    /**
     * @param  Collection<int, int>        $affixIds
     * @return Collection<int, AffixGroup>
     */
    public static function findMatchingAffixGroupsForAffixIds(Season $season, Collection $affixIds): Collection
    {
        $result = collect();

        $eligibleAffixGroups    = AffixGroup::where('season_id', $season->id)->get();
        $bestMatchingAffixCount = 0;
        foreach ($eligibleAffixGroups as $eligibleAffixGroup) {
            // We have to find the best matching affix group - if we don't have all the affixes we can just take the best guess
            $matchingAffixCount = $affixIds->diff($eligibleAffixGroup->affixes->pluck('affix_id'))->count();
            if ($bestMatchingAffixCount <= $matchingAffixCount) {
                if ($bestMatchingAffixCount < $matchingAffixCount) {
                    $result = collect();
                    // We found a better matching affix group
                    $bestMatchingAffixCount = $matchingAffixCount;
                }
                $result->push($eligibleAffixGroup);
            }
        }

        return $result;
    }
}
