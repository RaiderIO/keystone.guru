<?php

namespace App\Repositories\Database\LiveSession;

use App\Models\Enemy;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\LiveSession\LiveSessionOverpulledEnemyRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;

class LiveSessionOverpulledEnemyRepository extends DatabaseRepository implements LiveSessionOverpulledEnemyRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(LiveSessionOverpulledEnemy::class);
    }

    public function findByEnemy(LiveSession $liveSession, Enemy $enemy): ?LiveSessionOverpulledEnemy
    {
        return $this->queryByEnemy($liveSession, $enemy)->first();
    }

    public function firstOrNewByEnemy(LiveSession $liveSession, Enemy $enemy, int $killZoneId): LiveSessionOverpulledEnemy
    {
        return $this->queryByEnemy($liveSession, $enemy)->firstOrNew([
            'live_session_id' => $liveSession->id,
            'kill_zone_id'    => $killZoneId,
            'npc_id'          => $enemy->npc_id,
            'mdt_id'          => $enemy->mdt_id,
        ]);
    }

    public function createMissing(LiveSession $liveSession, array $overpulls): void
    {
        if ($overpulls === []) {
            return;
        }

        $toKey = static fn(LiveSessionOverpulledEnemy|Enemy $enemy): string => sprintf('%s-%s', $enemy->npc_id, $enemy->mdt_id);

        $recordedKeys = LiveSessionOverpulledEnemy::query()
            ->where('live_session_id', $liveSession->id)
            ->get(['npc_id', 'mdt_id'])
            ->mapWithKeys(static fn(LiveSessionOverpulledEnemy $overpulledEnemy): array => [$toKey($overpulledEnemy) => true])
            ->all();

        $rows = [];
        foreach ($overpulls as ['enemy' => $enemy, 'killZone' => $killZone]) {
            $key = $toKey($enemy);
            if (isset($recordedKeys[$key]) || isset($rows[$key])) {
                continue;
            }

            $rows[$key] = [
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => $killZone->id,
                'npc_id'          => $enemy->npc_id,
                'mdt_id'          => $enemy->mdt_id,
            ];
        }

        if ($rows !== []) {
            LiveSessionOverpulledEnemy::query()->insert(array_values($rows));
        }
    }

    /**
     * @return Builder<LiveSessionOverpulledEnemy>
     */
    private function queryByEnemy(LiveSession $liveSession, Enemy $enemy): Builder
    {
        return LiveSessionOverpulledEnemy::query()
            ->where('live_session_id', $liveSession->id)
            ->where('npc_id', $enemy->npc_id)
            ->where('mdt_id', $enemy->mdt_id);
    }
}
