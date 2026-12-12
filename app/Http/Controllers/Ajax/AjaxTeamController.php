<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamAddRouteFormRequest;
use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Http\Requests\Team\TeamAdFreeGiveawayAddFormRequest;
use App\Http\Requests\Team\TeamAdFreeGiveawayRemoveFormRequest;
use App\Http\Requests\Team\TeamChangeRoleFormRequest;
use App\Http\Requests\Team\TeamDefaultRoleFormRequest;
use App\Http\Requests\Team\TeamRemoveRouteFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Team;
use App\Models\User;
use App\Service\Patreon\PatreonServiceInterface;
use App\Service\Team\TeamMemberServiceInterface;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

class AjaxTeamController extends Controller
{
    public function changeDefaultRole(TeamDefaultRoleFormRequest $request, Team $team): Response
    {
        $team->update(['default_role' => $request->defaultRole()]);

        return response()->noContent();
    }

    /**
     * @throws Throwable
     */
    public function changeRole(
        TeamChangeRoleFormRequest  $request,
        Team                       $team,
        TeamMemberServiceInterface $teamMemberService,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        $teamMemberService->changeRole($user, $team, $request->targetUser(), $request->role());

        return response()->noContent();
    }

    /**
     * @throws Exception
     */
    public function addRoute(TeamAddRouteFormRequest $request, Team $team, DungeonRoute $dungeonroute): Response
    {
        $team->addRoute($dungeonroute);

        return response()->noContent();
    }

    /**
     * Adds every requested route or none: the same rules as addRoute() apply to each route, and one
     * route failing them leaves all of them where they were.
     *
     * @throws Throwable
     */
    public function addRoutes(TeamAddRoutesFormRequest $request, Team $team): JsonResponse
    {
        $dungeonRoutes = $request->dungeonRoutes();

        $addedPublicKeys = DB::transaction(static function () use ($team, $dungeonRoutes): array {
            $addedPublicKeys = [];
            foreach ($dungeonRoutes as $dungeonRoute) {
                if ($team->addRoute($dungeonRoute)) {
                    $addedPublicKeys[] = $dungeonRoute->public_key;
                }
            }

            return $addedPublicKeys;
        });

        return response()->json(['public_keys' => $addedPublicKeys]);
    }

    /**
     * @throws Exception
     */
    public function removeRoute(TeamRemoveRouteFormRequest $request, Team $team, DungeonRoute $dungeonroute): Response
    {
        $team->removeRoute($dungeonroute);

        return response()->noContent();
    }

    /**
     * @throws Throwable
     */
    public function removeMember(
        Request                    $request,
        Team                       $team,
        User                       $user,
        TeamMemberServiceInterface $teamMemberService,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $teamMemberService->removeMember($actor, $team, $user);

        return response()->noContent();
    }

    /**
     * Invalidate the current invite link and generate a new one.
     *
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    public function refreshInviteLink(Request $request, Team $team): array
    {
        $team->invite_code = Team::generateRandomPublicKey(12, 'invite_code');
        $team->save();

        return ['new_invite_link' => route('team.invite', ['invitecode' => $team->invite_code])];
    }

    public function addAdFreeGiveaway(
        TeamAdFreeGiveawayAddFormRequest $request,
        Team                             $team,
        User                             $user,
        PatreonServiceInterface          $patreonService,
    ): PatreonAdFreeGiveaway {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return $patreonService->grantAdFreeGiveaway($currentUser, $user);
    }

    public function removeAdFreeGiveaway(TeamAdFreeGiveawayRemoveFormRequest $request, Team $team, User $user): Response
    {
        $user->patreonAdFreeGiveaway?->delete();

        return response()->noContent();
    }
}
