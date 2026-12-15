<?php

namespace App\Models\CombatLog;

use App\Models\Traits\SerializesDates;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int         $id
 * @property string|null $combat_log_path
 * @property int|null    $run_id          The Raider.IO run this combat log belongs to, written by PollCombatLogRunsCommand.
 * @property int|null    $game_version_id The game version of the log, from its project and dungeon; NULL when unknown (rows from
 *                                        before it was recorded, Raider.IO claim rows, logs of an unknown project).
 * @property Carbon|null $retry_after     Set once, when the run's first attempt hit a transient Raider.IO failure: the
 *                                        poll may re-dispatch it once this has passed. The retry is spent once
 *                                        updated_at has moved past it; it is never set a second time.
 * @property bool        $extracted_data
 *
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @mixin Eloquent
 */
class ParsedCombatLog extends Model
{
    use SerializesDates;

    protected $connection = 'combatlog';

    public $timestamps = true;

    protected $fillable = [
        'combat_log_path',
        'run_id',
        'game_version_id',
        'retry_after',
        'extracted_data',
        'created_at',
        'updated_at',
    ];

    public function casts(): array
    {
        return [
            'run_id'          => 'integer',
            'game_version_id' => 'integer',
            'retry_after'     => 'datetime',
        ];
    }
}
