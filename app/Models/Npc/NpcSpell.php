<?php

namespace App\Models\Npc;

use App\Models\Spell\Spell;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int         $id
 * @property int         $npc_id
 * @property int         $spell_id
 * @property bool        $hidden_for_npc         Hidden for this NPC only; `spells.hidden_on_map` hides a spell for every NPC
 * @property Carbon|null $hidden_manually_set_at Set when an admin chose `hidden_for_npc`; npc:hideduplicatespells leaves such a row alone
 *
 * @property Npc        $npc
 * @property Spell|null $spell
 *
 * @mixin Eloquent
 */
class NpcSpell extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'id',
        'npc_id',
        'spell_id',
        'hidden_for_npc',
        'hidden_manually_set_at',
    ];

    protected $hidden = [
        'id',
        'npc_id',
    ];

    /** @return BelongsTo<Npc, $this> */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }

    /** @return BelongsTo<Spell, $this> */
    public function spell(): BelongsTo
    {
        return $this->belongsTo(Spell::class);
    }

    protected function casts(): array
    {
        return [
            'npc_id'                 => 'integer',
            'spell_id'               => 'integer',
            'hidden_for_npc'         => 'boolean',
            'hidden_manually_set_at' => 'datetime',
        ];
    }
}
