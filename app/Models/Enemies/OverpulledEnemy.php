<?php

namespace App\Models\Enemies;

use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\LiveSession\LiveSession;
use App\Models\Npc\Npc;
use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\JoinClause;

/**
 * @property int         $id
 * @property int         $live_session_id
 * @property int         $kill_zone_id
 * @property int         $enemy_id
 * @property int         $npc_id
 * @property int         $mdt_id
 * @property LiveSession $liveSession
 * @property KillZone    $killZone
 * @property Npc         $npc
 * @property Enemy       $enemy
 *
 * @mixin Eloquent
 *
 * @deprecated Mirror of {@see \App\Models\LiveSession\LiveSessionOverpulledEnemy}, written alongside it while the
 *             previous release still reads `overpulled_enemies`. Removed together with that table.
 */
class OverpulledEnemy extends Model
{
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'liveSession' => 'livesession',
        'killZone'    => 'killzone',
    ];

    protected $fillable = [
        'live_session_id',
        'kill_zone_id',
        'enemy_id',
        'npc_id',
        'mdt_id',
    ];

    protected $visible = [
        'enemy_id',
        'kill_zone_id',
    ];

    public $timestamps = false;

    /** @return BelongsTo<LiveSession, $this> */
    public function liveSession(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class);
    }

    /** @return BelongsTo<KillZone, $this> */
    public function killZone(): BelongsTo
    {
        return $this->belongsTo(KillZone::class);
    }

    /** @return BelongsTo<Npc, $this> */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }

    public function getEnemy(): Enemy
    {
        /** @var Enemy $result */
        $result = Enemy::select('enemies.*')
            ->join('overpulled_enemies', static function (JoinClause $clause) {
                $clause->on('overpulled_enemies.npc_id', 'enemies.npc_id')
                    ->on('overpulled_enemies.mdt_id', 'enemies.mdt_id');
            })
            ->join('live_sessions', 'live_sessions.id', 'overpulled_enemies.live_session_id')
            ->join('dungeon_routes', 'dungeon_routes.id', 'live_sessions.dungeon_route_id')
            ->whereColumn('enemies.mapping_version_id', 'dungeon_routes.mapping_version_id')
            ->where('overpulled_enemies.npc_id', $this->npc_id)
            ->where('overpulled_enemies.mdt_id', $this->mdt_id)
            ->first();

        return $result;
    }
}
