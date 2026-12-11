<?php

namespace App\Models\Npc;

use App\Models\Traits\SeederModel;
use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $npc_id
 * @property int $whitelist_npc_id
 * @property Npc $npc
 * @property Npc $whitelistNpc
 *
 * @mixin Eloquent
 */
class NpcBolsteringWhitelist extends Model
{
    use SeederModel;
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'whitelistNpc' => 'whitelistnpc',
    ];

    public $timestamps = false;

    protected $fillable = [
        'id',
        'npc_id',
        'whitelist_npc_id',
    ];

    public $with = ['whitelistNpc'];

    /** @return BelongsTo<Npc, $this> */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }

    /** @return BelongsTo<Npc, $this> */
    public function whitelistNpc(): BelongsTo
    {
        // Without to prevent infinite recursion
        return $this->belongsTo(Npc::class, 'whitelist_npc_id')->without('npcBolsteringWhitelists');
    }
}
