<?php

namespace App\Models\CombatLog;

use Database\Factories\CombatLog\CombatLogNpcWorthObservationFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What one combat log file showed about the hostile units of one NPC id, raw. Units are counted by GUID; "engaged"
 * means a player-side unit and the unit damaged each other, "killed" means it died after being engaged. Damage is
 * the amount minus overkill plus absorbed.
 *
 * @property int         $id
 * @property int         $dungeon_id
 * @property int         $npc_id
 * @property string      $run_key
 * @property string      $combat_log_path
 * @property int         $run_index           The run's position in the file, from 0; a file holds one run unless it is a raw multi-run log
 * @property int|null    $key_level
 * @property int|null    $affix_group_id
 * @property int|null    $season_id           The season the ingest knew the run was played in
 * @property Carbon|null $run_at              When the log says the run was played
 * @property int         $units_seen
 * @property int         $units_summoned      Units that were the target of an NPC's SPELL_SUMMON
 * @property int         $units_engaged
 * @property int         $units_killed
 * @property int         $max_hp              Summed over the engaged units
 * @property int         $killed_max_hp       Summed over the killed units
 * @property int         $engaged_ms          Summed over the engaged units, first engagement to death or last engagement
 * @property int         $damage_taken        From players, their pets and guardians
 * @property int         $killed_damage_taken The part of damage_taken the killed units took
 * @property int         $damage_done         To players
 * @property int         $player_deaths       Player deaths whose killing blow came from this NPC
 * @property array<int, array{
 *     casts_started: int,
 *     casts_interrupted: int,
 *     casts_completed: int,
 *     debuffs_applied: int,
 *     dispelled: int,
 *     purged: int,
 *     healing: int,
 * }> $spells keyed by spell id
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @mixin Eloquent
 */
class CombatLogNpcWorthObservation extends Model
{
    /** @use HasFactory<CombatLogNpcWorthObservationFactory> */
    use HasFactory;

    protected $connection = 'combatlog';

    protected $fillable = [
        'dungeon_id',
        'npc_id',
        'run_key',
        'combat_log_path',
        'run_index',
        'key_level',
        'affix_group_id',
        'season_id',
        'run_at',
        'units_seen',
        'units_summoned',
        'units_engaged',
        'units_killed',
        'max_hp',
        'killed_max_hp',
        'engaged_ms',
        'damage_taken',
        'killed_damage_taken',
        'damage_done',
        'player_deaths',
        'spells',
    ];

    public function casts(): array
    {
        return [
            'dungeon_id'          => 'integer',
            'npc_id'              => 'integer',
            'run_index'           => 'integer',
            'key_level'           => 'integer',
            'affix_group_id'      => 'integer',
            'season_id'           => 'integer',
            'run_at'              => 'datetime',
            'units_seen'          => 'integer',
            'units_summoned'      => 'integer',
            'units_engaged'       => 'integer',
            'units_killed'        => 'integer',
            'max_hp'              => 'integer',
            'killed_max_hp'       => 'integer',
            'engaged_ms'          => 'integer',
            'damage_taken'        => 'integer',
            'killed_damage_taken' => 'integer',
            'damage_done'         => 'integer',
            'player_deaths'       => 'integer',
            'spells'              => 'array',
        ];
    }
}
