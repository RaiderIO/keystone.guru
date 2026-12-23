<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamAddRouteFormRequest;
use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Http\Requests\Team\TeamAdFreeGiveawayAddFormRequest;
use App\Http\Requests\Team\TeamAdFreeGiveawayRemoveFormRequest;
use App\Http\Requests\Team\TeamChangeRoleFormRequest;
use App\Http\Requests\Team\TeamMemberRemovalImpactFormRequest;
use App\Http\Requests\Team\TeamRemoveRouteFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteServiceInterface;
use App\Service\Patreon\PatreonServiceInterface;
use App\Service\Team\TeamMemberServiceInterface;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Throwable;

class AjaxTeamController extends Controller
{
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
     * @throws Throwable
     */
    public function addRoute(
        TeamAddRouteFormRequest      $request,
        Team                         $team,
        DungeonRoute                 $dungeonroute,
        DungeonRouteServiceInterface $dungeonRouteService,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(static function () use ($team, $dungeonroute, $dungeonRouteService, $user): void {
            if ($team->addRoute($dungeonroute)) {
                $dungeonRouteService->publishToTeam($dungeonroute, $user);
            }
        });

        return response()->noContent();
    }

    /**
     * Adds every requested route or none: the same rules as addRoute() apply to each route, and one
     * route failing them leaves all of them where they were.
     *
     * @throws Throwable
     */
    public function addRoutes(
        TeamAddRoutesFormRequest     $request,
        Team                         $team,
        DungeonRouteServiceInterface $dungeonRouteService,
    ): JsonResponse {
        $dungeonRoutes = $request->dungeonRoutes();
        /** @var User $user */
        $user = $request->user();

        // The publish rules read every enemy of a route's mapping version; loaded here, routes of one version share them
        $dungeonRoutes->where('published_state_id', PublishedState::ALL[PublishedState::UNPUBLISHED])
            ->loadMissing('mappingVersion.enemies');

        [$addedPublicKeys, $unpublishedPublicKeys] = DB::transaction(static function () use ($team, $dungeonRoutes, $dungeonRouteService, $user): array {
            $addedPublicKeys       = [];
            $unpublishedPublicKeys = [];
            foreach ($dungeonRoutes as $dungeonRoute) {
                if (!$team->addRoute($dungeonRoute)) {
                    continue;
                }

                $addedPublicKeys[] = $dungeonRoute->public_key;
                if (!$dungeonRouteService->publishToTeam($dungeonRoute, $user)) {
                    $unpublishedPublicKeys[] = $dungeonRoute->public_key;
                }
            }

            return [$addedPublicKeys, $unpublishedPublicKeys];
        });

        return response()->json([
            'public_keys' => $addedPublicKeys,
            // On the team, but not visible to it until their author publishes them
            'unpublished_public_keys' => $unpublishedPublicKeys,
        ]);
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

        // The page of a team they left is closed to them, so the page they go to next confirms it
        if ($actor->is($user)) {
            Session::flash('status', __($team->exists
                ? 'controller.team.flash.left_team'
                : 'controller.team.flash.left_and_disbanded_team', ['team' => $team->name]));
        }

        return response()->noContent();
    }

    /**
     * What the team loses when this member leaves or is removed, for the dialog that asks to confirm it.
     */
    public function removalImpact(
        TeamMemberRemovalImpactFormRequest $request,
        Team                               $team,
        User                               $user,
        TeamMemberServiceInterface         $teamMemberService,
    ): JsonResponse {
        $impact = $teamMemberService->getRemovalImpact($team, $user);

        return response()->json([
            'route_count'    => $impact->routeCount,
            'new_admin_name' => $impact->newAdminName,
            'disbands_team'  => $impact->disbandsTeam,
        ]);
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
