<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamEditFormRequest;
use App\Models\Team;
use App\Models\User;
use App\Service\Team\TeamOverviewServiceInterface;
use Illuminate\Http\Response;

class AjaxTeamOverviewController extends Controller
{
    private const int REMEMBER_MINUTES = 60 * 24 * 90;

    /**
     * The content of the team's overview for the lineup, dungeon and key level in the query. Remembers them for this team.
     */
    public function view(
        TeamEditFormRequest          $request,
        Team                         $team,
        TeamOverviewServiceInterface $teamOverviewService,
    ): Response {
        /** @var User $user */
        $user         = $request->user();
        $teamOverview = $teamOverviewService->getOverview(
            $team,
            $request->getSeason(),
            $user,
            $request->getOverviewChoice(),
            $request->getRememberedOverviewChoice(),
        );

        $response = response()->view('team.overview.content', [
            'team'                      => $team,
            'teamOverview'              => $teamOverview,
            'userCanAddRoute'           => $team->canAddRoute($user),
            'userCanManageAgreedRoutes' => $user->can('manage-agreed-routes', $team),
        ]);

        return $teamOverview === null ? $response : $response->withCookie(cookie(
            TeamEditFormRequest::getOverviewCookieName($team),
            (string)json_encode($teamOverview->getChoice()->toArray()),
            self::REMEMBER_MINUTES,
        ));
    }
}
