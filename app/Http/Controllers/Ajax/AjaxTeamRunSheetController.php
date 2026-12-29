<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamRunSheetFormRequest;
use App\Models\Team;
use App\Models\User;
use App\Service\Team\Dtos\TeamOverviewChoice;
use App\Service\Team\TeamOverviewServiceInterface;
use Illuminate\Http\Response;

class AjaxTeamRunSheetController extends Controller
{
    /**
     * The run sheet on the team's Routes tab, for the lineup in the query and with at most one row open. Remembers the
     * lineup for this team, together with the rest of what is in the address.
     */
    public function view(
        TeamRunSheetFormRequest      $request,
        Team                         $team,
        TeamOverviewServiceInterface $teamOverviewService,
    ): Response {
        /** @var User $user */
        $user         = $request->user();
        $remembered   = $request->getRememberedOverviewChoice();
        $teamOverview = $teamOverviewService->getOverview(
            $team,
            $request->getSeason(),
            $user,
            $request->getRunSheetChoice(),
            $remembered,
        );

        $response = response()->view('team.runsheet.content', [
            'team'                        => $team,
            'teamOverview'                => $teamOverview,
            'userCanAddRoute'             => $team->canAddRoute($user),
            'userCanManageAssignedRoutes' => $user->can('manage-assigned-routes', $team),
            // A dungeon that left the season has no row
            'isOpen'       => $teamOverview !== null && $request->getOpenDungeon() === $teamOverview->dungeon->slug,
            'wantedLevels' => $request->getWantedLevels(),
        ]);

        $choice = $request->getOverviewChoice();

        return $teamOverview === null ? $response : $response->withCookie($request->makeOverviewCookie(new TeamOverviewChoice(
            $teamOverview->getChoice()->lineup,
            $choice->dungeon ?? $remembered->dungeon,
            $choice->level ?? $remembered->level,
        )));
    }
}
