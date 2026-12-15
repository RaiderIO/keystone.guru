<?php

namespace App\Models\CombatLog;

use App\Models\Spell\Spell;
use App\Models\Traits\HasCombatLogGameVersion;
use App\Models\Traits\RelatesToDefaultConnectionModels;
use App\Models\Traits\SerializesDates;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int                     $id
 * @property int                     $spell_id
 * @property int|null                $game_version_id NULL for rows written before it was recorded, which were all Retail.
 * @property CombatLogSpellEventType $event_type
 * @property SpellProperty|null      $property
 * @property string|null             $combat_log_path
 * @property int|null                $fact_days
 * @property int|null                $subject_days
 *
 * @property Carbon $created_at
 *
 * @property Spell|null $spell
 *
 * @mixin Eloquent
 */
class CombatLogSpellEvent extends Model
{
    use HasCombatLogGameVersion, RelatesToDefaultConnectionModels, SerializesDates;

    protected $connection = 'combatlog';

    public const UPDATED_AT = null;

    protected $fillable = [
        'spell_id',
        'game_version_id',
        'event_type',
        'property',
        'combat_log_path',
        'fact_days',
        'subject_days',
    ];

    public function casts(): array
    {
        return [
            'event_type' => CombatLogSpellEventType::class,
            'property'   => SpellProperty::class,
        ];
    }

    /** @return BelongsTo<Spell, $this> */
    public function spell(): BelongsTo
    {
        return $this->belongsTo(Spell::class);
    }
}
