<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\LiveSession\LiveSessionKeptEnemyFormRequest;
use App\Jobs\LiveSession\ProcessLiveSessionCombatLogBuffer;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionEnemyStateType;
use App\Models\User;
use App\Repositories\Interfaces\LiveSession\LiveSessionEnemyStateRepositoryInterface;
use App\Service\LiveSession\Dtos\LiveSessionStateBroadcastResult;
use App\Service\LiveSession\LiveSessionStateServiceInterface;
use Illuminate\Support\Facades\DB;

/**
 * The enemies a viewer chose to kill after all, which are left out of the enemies the live session suggests to skip.
 *
 * @phpstan-import-type LiveSessionState from LiveSessionStateServiceInterface
 */
class AjaxLiveSessionKeptEnemyController extends Controller
{
    /**
     * @return LiveSessionState
     */
    public function store(
        LiveSessionStateServiceInterface         $liveSessionStateService,
        LiveSessionEnemyStateRepositoryInterface $liveSessionEnemyStateRepository,
        LiveSessionKeptEnemyFormRequest          $request,
        DungeonRoute                             $dungeonRoute,
        LiveSession                              $liveSession,
    ): array {
        DB::transaction(static function () use ($request, $liveSession, $liveSessionEnemyStateRepository): void {
            foreach ($request->getEnemies() as $enemy) {
                if ($enemy->npc_id !== null && $enemy->mdt_id !== null) {
                    $liveSessionEnemyStateRepository->addEnemy($liveSession, LiveSessionEnemyStateType::Kept, $enemy->npc_id, $enemy->mdt_id);
                }
            }
        }, 3);

        /** @var User $user */
        $user = $request->user();

        return $this->broadcastState($liveSessionStateService, $liveSession, $user);
    }

    /**
     * @return LiveSessionState
     */
    public function delete(
        LiveSessionStateServiceInterface         $liveSessionStateService,
        LiveSessionEnemyStateRepositoryInterface $liveSessionEnemyStateRepository,
        LiveSessionKeptEnemyFormRequest          $request,
        DungeonRoute                             $dungeonRoute,
        LiveSession                              $liveSession,
    ): array {
        DB::transaction(static function () use ($request, $liveSession, $liveSessionEnemyStateRepository): void {
            foreach ($request->getEnemies() as $enemy) {
                if ($enemy->npc_id !== null && $enemy->mdt_id !== null) {
                    $liveSessionEnemyStateRepository->removeEnemy($liveSession, LiveSessionEnemyStateType::Kept, $enemy->npc_id, $enemy->mdt_id);
                }
            }
        }, 3);

        /** @var User $user */
        $user = $request->user();

        return $this->broadcastState($liveSessionStateService, $liveSession, $user);
    }

    /**
     * @return LiveSessionState The state as it is after the broadcast
     */
    private function broadcastState(LiveSessionStateServiceInterface $liveSessionStateService, LiveSession $liveSession, User $user): array
    {
        // The job delivers the state it finds undelivered, and releases itself to try again while that keeps failing
        if ($liveSessionStateService->broadcastState($liveSession, $user) === LiveSessionStateBroadcastResult::Failed) {
            ProcessLiveSessionCombatLogBuffer::dispatch($liveSession->id);
        }

        return $liveSessionStateService->getState($liveSession);
    }
}
