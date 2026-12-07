<?php

namespace App\Repositories\Database\LiveSession;

use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionPlayerPosition;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\LiveSession\LiveSessionPlayerPositionRepositoryInterface;
use Illuminate\Support\Collection;

class LiveSessionPlayerPositionRepository extends DatabaseRepository implements LiveSessionPlayerPositionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(LiveSessionPlayerPosition::class);
    }

    public function updateOrCreateByPlayerGuid(LiveSession $liveSession, string $playerGuid, array $attributes): LiveSessionPlayerPosition
    {
        return LiveSessionPlayerPosition::query()->updateOrCreate(
            [
                'live_session_id' => $liveSession->id,
                'player_guid'     => $playerGuid,
            ],
            $attributes,
        );
    }

    public function getByLiveSessionWithFloor(LiveSession $liveSession): Collection
    {
        return $liveSession->playerPositions()
            ->with('floor')
            ->orderBy('player_guid')
            ->get();
    }
}
