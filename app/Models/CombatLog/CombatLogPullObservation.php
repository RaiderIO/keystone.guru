<?php

namespace App\Models\CombatLog;

use Database\Factories\CombatLog\CombatLogPullObservationFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One pull in one combat log file, raw: a block of combat that starts when the party engages a hostile unit and ends
 * once every unit in it died or none of them was engaged for a while. Pulls that overlap are one block.
 *
 * @property int                                          $id
 * @property int                                          $dungeon_id
 * @property string                                       $run_key
 * @property string                                       $combat_log_path
 * @property int                                          $run_index       The run's position in the file, from 0
 * @property int                                          $pull_index      The pull's position in its run, from 0
 * @property int|null                                     $key_level
 * @property int|null                                     $affix_group_id
 * @property int|null                                     $season_id       The season the ingest knew the run was played in
 * @property Carbon|null                                  $run_at          When the log says the run was played
 * @property int|null                                     $encounter_id    The ENCOUNTER_START id the pull started in, not the journal id
 * @property int                                          $duration_ms
 * @property array<int, array{engaged: int, killed: int}> $npcs            Unit counts keyed by NPC id
 * @property int                                          $killed_max_hp
 * @property int                                          $player_deaths
 * @property list<int>                                    $party_spec_ids  Every spec COMBATANT_INFO showed in the file, one per player
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @mixin Eloquent
 */
class CombatLogPullObservation extends Model
{
    /** @use HasFactory<CombatLogPullObservationFactory> */
    use HasFactory;

    protected $connection = 'combatlog';

    protected $fillable = [
        'dungeon_id',
        'run_key',
        'combat_log_path',
        'run_index',
        'pull_index',
        'key_level',
        'affix_group_id',
        'season_id',
        'run_at',
        'encounter_id',
        'duration_ms',
        'npcs',
        'killed_max_hp',
        'player_deaths',
        'party_spec_ids',
    ];

    public function casts(): array
    {
        return [
            'dungeon_id'     => 'integer',
            'run_index'      => 'integer',
            'pull_index'     => 'integer',
            'key_level'      => 'integer',
            'affix_group_id' => 'integer',
            'season_id'      => 'integer',
            'run_at'         => 'datetime',
            'encounter_id'   => 'integer',
            'duration_ms'    => 'integer',
            'npcs'           => 'array',
            'killed_max_hp'  => 'integer',
            'player_deaths'  => 'integer',
            'party_spec_ids' => 'array',
        ];
    }
}
