<?php

namespace App\Models\CombatLog;

use App\Models\Npc\Npc;
use App\Models\Traits\HasCombatLogGameVersion;
use App\Models\Traits\HasGenericModelRelation;
use App\Models\Traits\RelatesToDefaultConnectionModels;
use App\Models\Traits\SerializesDates;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int                   $id
 * @property int                   $npc_id
 * @property int|null              $game_version_id NULL for rows written before it was recorded, which were all Retail.
 * @property CombatLogNpcEventType $event_type
 * @property class-string<Model>   $model_class
 * @property int                   $model_id
 * @property string|null           $combat_log_path
 * @property int|null              $fact_days
 * @property int|null              $subject_days
 *
 * @property Carbon $created_at
 *
 * @property Npc        $npc
 * @property Model|null $model
 *
 * @mixin Eloquent
 */
class CombatLogNpcEvent extends Model
{
    use HasCombatLogGameVersion, HasGenericModelRelation, RelatesToDefaultConnectionModels, SerializesDates;

    protected $connection = 'combatlog';

    public const UPDATED_AT = null;

    protected $fillable = [
        'npc_id',
        'game_version_id',
        'event_type',
        'model_class',
        'model_id',
        'combat_log_path',
        'fact_days',
        'subject_days',
    ];

    public function casts(): array
    {
        return [
            'event_type' => CombatLogNpcEventType::class,
        ];
    }

    /** @return BelongsTo<Npc, $this> */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }
}
