<?php

namespace App\Http\Controllers\Ajax;

use App\Events\LiveSession\StopEvent;
use App\Http\Controllers\Controller;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use App\Service\LiveSession\LiveSessionStateServiceInterface;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Teapot\StatusCode\Http;

/**
 * @phpstan-import-type LiveSessionState from LiveSessionStateServiceInterface
 */
class AjaxLiveSessionController extends Controller
{
    /**
     * The current live state of the session, in the same shape the map context and the state broadcasts carry.
     *
     * @return LiveSessionState
     */
    public function state(
        LiveSessionStateServiceInterface $liveSessionStateService,
        DungeonRoute                     $dungeonRoute,
        LiveSession                      $liveSession,
    ): array {
        return $liveSessionStateService->getState($liveSession);
    }

    /**
     * @return Response|ResponseFactory|array<string, float|int|null>
     */
    public function delete(Request $request, DungeonRoute $dungeonRoute, LiveSession $liveSession)
    {
        // $dungeonRoute is unused below - kept only so the {dungeonRoute}/live/{liveSession} route's
        // implicit model binding still resolves both segments; dropping it entirely made the
        // CallableDispatcher's positional parameter resolution hand the raw dungeonRoute route
        // parameter to $liveSession instead.
        try {
            if ($liveSession->expires_at === null) {
                $expiresHours = config('keystoneguru.live_sessions.expires_hours');

                $liveSession->expires_at = now()->addHours($expiresHours);
                $liveSession->save();

                if (Auth::check()) {
                    /** @var User $user */
                    $user = Auth::user();

                    try {
                        broadcast(new StopEvent($liveSession, $user));
                    } catch (BroadcastException) {
                        // Ignore broadcast failures
                    }
                }

                // Convert to seconds
                $result = ['expires_in' => $expiresHours * 3600];
            } else {
                $result = ['expires_in' => $liveSession->getExpiresInSeconds()];
            }
        } catch (Exception) {
            $result = response(__('controller.generic.error.not_found'), Http::NOT_FOUND);
        }

        return $result;
    }
}
