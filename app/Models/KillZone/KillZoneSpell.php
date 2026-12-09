<?php

namespace App\Models\KillZone;

use App\Models\Spell\Spell;
use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int      $id
 * @property int      $kill_zone_id
 * @property int      $spell_id
 * @property KillZone $killZone
 * @property Spell    $spell
 *
 * @mixin Eloquent
 */
class KillZoneSpell extends Model
{
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'killZone' => 'killzone',
    ];

    public $hidden = [
        'id',
        'kill_zone_id',
    ];

    public $timestamps = false;

    protected $fillable = [
        'kill_zone_id',
        'spell_id',
    ];

    /** @return BelongsTo<KillZone, $this> */
    public function killZone(): BelongsTo
    {
        return $this->belongsTo(KillZone::class);
    }

    /** @return BelongsTo<Spell, $this> */
    public function spell(): BelongsTo
    {
        return $this->belongsTo(Spell::class);
    }
}
