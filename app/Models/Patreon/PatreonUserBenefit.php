<?php

namespace App\Models\Patreon;

use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $patreon_user_link_id
 * @property int $patreon_benefit_id
 *
 * @mixin Eloquent
 */
class PatreonUserBenefit extends Model
{
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'patreonUserLink' => 'patreonuserlink',
        'patreonBenefit'  => 'patreonbenefit',
    ];

    protected $fillable = [
        'patreon_user_link_id',
        'patreon_benefit_id',
    ];

    /** @return BelongsTo<PatreonUserLink, $this> */
    public function patreonUserLink(): BelongsTo
    {
        return $this->belongsTo(PatreonUserLink::class);
    }

    /** @return BelongsTo<PatreonBenefit, $this> */
    public function patreonBenefit(): BelongsTo
    {
        return $this->belongsTo(PatreonBenefit::class);
    }
}
