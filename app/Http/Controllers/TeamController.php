<?php
/**
 * Created by PhpStorm.
 * User: wouterk
 * Date: 12-4-2019
 * Time: 00:02
 */

namespace App\Http\Controllers;

use App\Http\Requests\Team\TeamDeleteFormRequest;
use App\Http\Requests\Team\TeamEditFormRequest;
use App\Http\Requests\Team\TeamInviteFormRequest;
use App\Http\Requests\Team\TeamTagFormRequest;
use App\Http\Requests\TeamFormRequest;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Team\TeamLineupServiceInterface;
use App\Service\Team\TeamOverviewServiceInterface;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Session;

class TeamController extends Controller
{
    /**
     * @return mixed
     *
     * @throws Exception
     */
    public function store(TeamFormRequest $request, ?Team $team = null)
    {
        $validated = $request->validated();
        $new       = $team === null;

        if ($new) {
            $team              = new Team();
            $team->name        = $validated['name'];
            $team->public_key  = Team::generateRandomPublicKey();
            $team->invite_code = Team::generateRandomPublicKey(12, 'invite_code');
        }

        if (array_key_exists('vanity_key', $validated)) {
            $team->vanity_key = $validated['vanity_key'];
        }

        $team->description = $validated['description'];

        // Update or insert it
        if ($team->save()) {
            $logo = $request->file('logo');

            // Save was successful, now do any file handling that may be necessary
            if (isset($validated['logo'])) {
                $team->saveUploadedFile($validated['logo']);
            }

            if ($new) {
                // If saving team + logo was successful, save our own user as its first member
                /** @var User $user */
                $user = $request->user();
                $team->addMember($user, TeamUserRole::Admin);
            }
        }

        return $team;
    }

    /**
     * @return View
     */
    public function create(): View
    {
        return view('team.new');
    }

    public function edit(
        TeamEditFormRequest          $request,
        Team                         $team,
        TeamOverviewServiceInterface $teamOverviewService,
        TeamLineupServiceInterface   $teamLineupService,
    ): View|RedirectResponse {
        if (($request->route()?->originalParameters()['team'] ?? '') !== $team->getRouteKey()) {
            return redirect(route('team.edit', ['team' => $team, ...$request->getOverviewChoice()->toArray()]), 301);
        }

        /** @var User $user */
        $user                      = $request->user();
        $userCanManageAgreedRoutes = $user->can('manage-agreed-routes', $team);

        return view('team.edit', [
            'userHasAdFreeTeamMembersPatreonBenefit' => $user->hasPatreonBenefit(PatreonBenefit::AD_FREE_TEAM_MEMBERS),
            'userAdFreeTeamMembersRemaining'         => PatreonAdFreeGiveaway::getCountLeft($user),
            'userAdFreeTeamMembersMax'               => config('keystoneguru.patreon.ad_free_giveaways'),
            'userIsModerator'                        => $team->isUserModerator($user) || $user->hasRole(Role::ROLE_ADMIN),
            'userCanAddRoute'                        => $team->canAddRoute($user),
            'userCanRemoveOwnRoute'                  => $team->canRemoveOwnRoute($user),
            'userCanManageAgreedRoutes'              => $userCanManageAgreedRoutes,
            'lineups'                                => $userCanManageAgreedRoutes ? $teamLineupService->getLineupsWithAgreedRouteCounts($team) : null,
            'team'                                   => $team,
            'teamOverview'                           => $teamOverviewService->getOverview(
                $team,
                $request->getSeason(),
                $user,
                $request->getOverviewChoice(),
                $request->getRememberedOverviewChoice(),
            ),
        ]);
    }

    public function delete(TeamDeleteFormRequest $request, Team $team): RedirectResponse
    {
        $team->delete();

        return redirect()->route('team.list');
    }

    /**
     * @throws Exception
     */
    public function update(TeamFormRequest $request, Team $team): RedirectResponse
    {
        $this->store($request, $team);

        // Message to the user
        Session::flash('status', __('controller.team.flash.team_updated'));

        return redirect()->route('team.edit', $team)->withFragment('settings');
    }

    /**
     * @throws Exception
     */
    public function savenew(TeamFormRequest $request): RedirectResponse
    {
        // Store it and show the edit page
        $team = $this->store($request);

        // Message to the user
        Session::flash('status', __('controller.team.flash.team_created'));

        return redirect()->route('team.edit', ['team' => $team]);
    }

    /**
     * Handles the viewing of a collection of items in a table.
     *
     * @return View
     */
    public function get(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('team.list', ['models' => $user->teams]);
    }

    /**
     * @return View
     */
    public function invite(TeamInviteFormRequest $request)
    {
        $team = $request->getTeam();

        if ($team->isUserMember($request->user())) {
            return view('team.invite', [
                'team'   => $team,
                'member' => true,
            ]);
        }

        return view('team.invite', ['team' => $team]);
    }

    /**
     * @return View|RedirectResponse
     */
    public function inviteaccept(TeamInviteFormRequest $request)
    {
        $team = $request->getTeam();

        if ($team->isUserMember($request->user())) {
            $result = view('team.invite', [
                'team'   => $team,
                'member' => true,
            ]);
        } else {
            /** @var User $user */
            $user = $request->user();
            $team->addMember($user, TeamUserRole::Member);

            Session::flash('status', sprintf(__('controller.team.flash.invite_accept_success'), $team->name));
            $result = redirect()->route('team.edit', ['team' => $team]);
        }

        return $result;
    }

    public function inviteacceptredirect(string $invitecode): RedirectResponse
    {
        return redirect()->route('team.invite', ['invitecode' => $invitecode]);
    }

    /**
     * Creates a tag from the tag manager
     */
    public function createTag(TeamTagFormRequest $request, Team $team): RedirectResponse
    {
        $error = [];

        $tagCategoryId = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM];

        if (!Tag::where('name', $request->get('tag_name_new'))
            ->where('context_id', $team->id)
            ->where('context_class', Team::class)
            ->where('tag_category_id', $tagCategoryId)
            ->exists()) {
            Tag::saveFromRequest($request, $team, $tagCategoryId);

            Session::flash('status', __('controller.team.flash.tag_created_successfully'));
        } else {
            $error = ['tag_name_new' => __('controller.team.flash.tag_already_exists')];
        }

        return redirect()->route('team.edit', $team)->withFragment('settings')->withErrors($error);
    }
}
