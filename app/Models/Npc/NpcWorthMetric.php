<?php

namespace App\Models\Npc;

use App\Models\Dungeon;
use App\Models\Season;
use Database\Factories\Npc\NpcWorthMetricFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What the combat logs of one season and key level bracket showed about killing one NPC id in one dungeon, summed
 * across runs,
 * built by `combatlog:buildnpcworthmetrics` from `combat_log_npc_worth_observations` and
 * `combat_log_pull_observations`. Derived from combat logs only, so a deleted row comes back with the next build
 * rather than from a seeder.
 *
 * @property int      $id
 * @property int|null $season_id           Set on every row a build writes
 * @property int      $dungeon_id
 * @property int      $npc_id
 * @property int      $key_level_min
 * @property int|null $key_level_max       Null for the open-ended top bracket
 * @property int      $run_count           Runs of the dungeon in the bracket, whether they met the NPC or not
 * @property int      $runs_seen           Runs that saw at least one unit of the NPC
 * @property int      $runs_killed         Runs that killed at least one unit of the NPC
 * @property int      $units_seen
 * @property int      $units_summoned
 * @property int      $units_engaged
 * @property int      $units_killed
 * @property int      $killed_max_hp       Summed over the killed units
 * @property int      $killed_damage_taken Damage the killed units took from players, overkill removed
 * @property int      $engaged_ms          Summed over the engaged units
 * @property int      $damage_done         To players
 * @property int      $player_deaths       Player deaths whose killing blow came from the NPC
 * @property int      $casts_started
 * @property int      $casts_interrupted
 * @property int      $casts_completed
 * @property int      $debuffs_applied     Debuffs the NPC applied to players
 * @property int      $dispelled           Player dispels of the NPC's debuffs
 * @property int      $purged              Player purges and soothes on the NPC
 * @property int      $healing             Healing the NPC did to other enemies
 * @property int|null $boss_attempts       Pulls that engaged the NPC; bosses only
 * @property int|null $boss_kills          Pulls that killed the NPC; bosses only
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property Season|null $season
 * @property Dungeon     $dungeon
 * @property Npc         $npc
 *
 * @mixin Eloquent
 */
class NpcWorthMetric extends Model
{
    /** @use HasFactory<NpcWorthMetricFactory> */
    use HasFactory;

    protected $fillable = [
        'season_id',
        'dungeon_id',
        'npc_id',
        'key_level_min',
        'key_level_max',
        'run_count',
        'runs_seen',
        'runs_killed',
        'units_seen',
        'units_summoned',
        'units_engaged',
        'units_killed',
        'killed_max_hp',
        'killed_damage_taken',
        'engaged_ms',
        'damage_done',
        'player_deaths',
        'casts_started',
        'casts_interrupted',
        'casts_completed',
        'debuffs_applied',
        'dispelled',
        'purged',
        'healing',
        'boss_attempts',
        'boss_kills',
    ];

    public function casts(): array
    {
        return [
            'season_id'           => 'integer',
            'dungeon_id'          => 'integer',
            'npc_id'              => 'integer',
            'key_level_min'       => 'integer',
            'key_level_max'       => 'integer',
            'run_count'           => 'integer',
            'runs_seen'           => 'integer',
            'runs_killed'         => 'integer',
            'units_seen'          => 'integer',
            'units_summoned'      => 'integer',
            'units_engaged'       => 'integer',
            'units_killed'        => 'integer',
            'killed_max_hp'       => 'integer',
            'killed_damage_taken' => 'integer',
            'engaged_ms'          => 'integer',
            'damage_done'         => 'integer',
            'player_deaths'       => 'integer',
            'casts_started'       => 'integer',
            'casts_interrupted'   => 'integer',
            'casts_completed'     => 'integer',
            'debuffs_applied'     => 'integer',
            'dispelled'           => 'integer',
            'purged'              => 'integer',
            'healing'             => 'integer',
            'boss_attempts'       => 'integer',
            'boss_kills'          => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * @return BelongsTo<Dungeon, $this>
     */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /**
     * @return BelongsTo<Npc, $this>
     */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }

    /**
     * The share of the bracket's runs that killed at least one unit of the NPC, from 0 to 1.
     */
    public function getKillRate(): ?float
    {
        return $this->run_count > 0 ? $this->runs_killed / $this->run_count : null;
    }

    /**
     * The damage players dealt to the killed units per point of their max health: above 1 for shields and heals,
     * below 1 for scripted deaths.
     */
    public function getEffectiveHealthMultiplier(): ?float
    {
        return $this->killed_max_hp > 0 ? $this->killed_damage_taken / $this->killed_max_hp : null;
    }

    public function getDamageDonePerUnitSecond(): ?float
    {
        return $this->engaged_ms > 0 ? $this->damage_done / ($this->engaged_ms / 1000) : null;
    }

    public function getInterruptsPerUnitMinute(): ?float
    {
        return $this->getPerUnitMinute($this->casts_interrupted);
    }

    /**
     * The share of the NPC's casts the party interrupted, from 0 to 1.
     */
    public function getInterruptedShare(): ?float
    {
        $casts = max($this->casts_started, $this->casts_interrupted);

        return $casts > 0 ? $this->casts_interrupted / $casts : null;
    }

    public function getDispelsPerUnitMinute(): ?float
    {
        return $this->getPerUnitMinute($this->dispelled);
    }

    public function getPurgesPerUnitMinute(): ?float
    {
        return $this->getPerUnitMinute($this->purged);
    }

    public function getHealingPerUnitSecond(): ?float
    {
        return $this->engaged_ms > 0 ? $this->healing / ($this->engaged_ms / 1000) : null;
    }

    /**
     * The share of pulls on the boss that did not kill it, from 0 to 1; null for an NPC that is no boss.
     */
    public function getWipeRate(): ?float
    {
        if ($this->boss_attempts === null || $this->boss_attempts === 0) {
            return null;
        }

        return max(0, $this->boss_attempts - (int)$this->boss_kills) / $this->boss_attempts;
    }

    private function getPerUnitMinute(int $count): ?float
    {
        return $this->engaged_ms > 0 ? $count / ($this->engaged_ms / 60_000) : null;
    }
}
