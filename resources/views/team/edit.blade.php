<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\Collection;

/**
 * @var Team $team
 * @var bool $userIsModerator
 * @var bool $userCanAddRoute
 * @var bool $userCanRemoveOwnRoute
 * @var bool $userHasAdFreeTeamMembersPatreonBenefit
 * @var int  $userAdFreeTeamMembersRemaining
 * @var int  $userAdFreeTeamMembersMax
 * @var bool $userCanManageAssignedRoutes
 * @var TeamOverview|null $teamOverview
 * @var Collection<int, DungeonRouteCollection> $dungeonRouteCollections Published to the team
 * @var array{dungeonRoutes: Collection<int, Collection<int, DungeonRoute>>, coveredDungeonCounts: Collection<int, int>} $dungeonRouteCollectionTileContents
 * @var Collection<int, TeamLineup>|null $lineups Null for whoever may not manage them
 * @var Collection<int, int>|null $copyableRouteCounts Null for whoever may not manage them
 */

$title                        = sprintf(__('view_team.edit.title'), $team->name);
$overviewInlineId             = 'team_edit_overview';
$runSheetInlineId             = 'team_edit_run_sheet';
$routesTableInlineId          = 'team_edit_routes_table';
$routePublishingTableInlineId = 'team_edit_route_publishing_table';
$routePickerId                = 'team_edit_route_picker';
$visibleRouteCount            = $team->getVisibleRouteCount();
// The inline code only activates once every dependency has, so it may only list the ones rendered for this user
$dependenciesById = array_values(array_filter([
    $overviewInlineId,
    $runSheetInlineId,
    $routesTableInlineId,
    $userIsModerator ? $routePublishingTableInlineId : null,
    $userCanAddRoute ? $routePickerId : null,
]));

/** @var User $user */
$user = Auth::user();
// A site admin opening a team they are not in still needs it selected in the team switcher
$switchableTeams = $user->teams->contains($team) ? $user->teams : $user->teams->concat([$team]);
// Site admins act as the team's admin on this page
$currentUserRole = $user->hasRole(Role::ROLE_ADMIN) ? TeamUserRole::Admin : $team->getUserRole($user);
$tabs            = [
    ['target' => 'overview', 'text' => __('view_team.edittabs.overview.title')],
    ['target' => 'routes', 'text' => __('view_team.edittabs.routes.title'), 'count' => $visibleRouteCount],
    ['target' => 'members', 'text' => __('view_team.edittabs.members.title'), 'count' => $team->teamUsers->count()],
];
// Tags, details and route publishing are for moderators
if ($userIsModerator) {
    $tabs[] = ['target' => 'settings', 'text' => __('view_team.edittabs.settings.title')];
}

$data = [];
foreach ($team->teamUsers as $teamUser) {
    /** @var TeamUser $teamUser */
    $hasAdFreeGiveaway = $teamUser->user->hasAdFreeGiveaway();

    $data[] = [
        'user_id'                              => $teamUser->user->id,
        'name'                                 => $teamUser->user->name,
        'join_date'                            => $teamUser->created_at->toDateTimeString(),
        'role'                                 => $teamUser->role->value,
        // Any and all roles that the user may assign to other users
        'assignable_roles'                     => array_map(static fn(TeamUserRole $role): string => $role->value, $team->getAssignableRoles($user, $teamUser->user)),
        'has_ad_free'                          => $teamUser->user->hasPatreonBenefit(PatreonBenefit::AD_FREE),
        'has_ad_free_giveaway'                 => $hasAdFreeGiveaway,
        'has_ad_free_giveaway_by_current_user' => $hasAdFreeGiveaway && $teamUser->user->getAdFreeGiveawayUser()?->id === $user->id,
    ];
}
?>
@extends('layouts.sitepage', [
    'title' => $title,
    'breadcrumbsParams' => [$team],
    'rootClass' => 'container team_page',
    'disableDefaultRootClasses' => true,
])
@include('common.general.inline', ['path' => 'team/edit', 'options' => [
    'dependenciesById' => $dependenciesById,
    'overviewInlineId' => $overviewInlineId,
    'runSheetInlineId' => $runSheetInlineId,
    'routesTableInlineId' => $routesTableInlineId,
    'routePickerInlineId' => $userCanAddRoute ? $routePickerId : null,

    'data' => $data,
    'teamName' => $team->name,
    'userIsModerator' => $userIsModerator,
    'userCanRemoveOwnRoute' => $userCanRemoveOwnRoute,
    'currentUserId' => $user->id,
    'currentUserName' => $user->name,
    'currentUserRole' => $currentUserRole?->value,
    'adFreeGiveawayLeft' => $userAdFreeTeamMembersRemaining,

    'teamListUrl' => route('team.list'),
    'changeRoleUrl' => route('ajax.team.changerole', ['team' => $team->public_key]),
    'removeRouteUrl' => route('ajax.team.route.delete', ['team' => $team->public_key, 'dungeonroute' => ':publicKey']),
    'removeMemberUrl' => route('ajax.team.member.delete', ['team' => $team->public_key, 'user' => ':id']),
    'removalImpactUrl' => route('ajax.team.member.removalimpact', ['team' => $team->public_key, 'user' => ':id']),
    'adFreeGiveawayUrl' => route('ajax.team.member.adfree.create', ['team' => $team->public_key, 'user' => ':id']),
    'refreshInviteLinkUrl' => route('ajax.team.refreshlink', ['team' => $team->public_key]),

    'tabsSelector' => '#team_tabs',
    'routesTabSelector' => '#routes_tab',
    'routesTableSelector' => '#routes_table',
    'allRoutesSelector' => '#team_all_routes',
    'noRoutesSelector' => '#team_no_routes',
    'routeCountSelector' => '#routes_tab .team_tab_count',
    'memberCountSelector' => '#members_tab .team_tab_count',
    'inviteLinkCopyButtonSelector' => '#team_invite_link_copy_to_clipboard',
    'inviteLinkInputSelector' => '#team_members_invite_link',
    'inviteLinkRefreshSelector' => '#team_invite_link_refresh',
    'addRouteBtnSelector' => '#add_route_btn',
    'deleteTeamSelector' => '#delete_team',
    'dungeonrouteFilterSelector' => '#dungeonroute_filter',
    'teamMembersTableSelector' => '#team_members_table',
    'detailsMethodInputSelector' => '#details [name="_method"]',
    'detailsFormSelector' => '#details form',
]])

@include('common.general.inline', ['path' => 'common/general/menuitemsanchor'])

@section('scripts')
    @parent

    <script type="text/javascript">
        var _currentUserId = {{ $user->id }};
        var _currentUserName = "{{ $user->name }}";
    </script>
@endsection

@section('content')
    @include('team.edit.header', [
        'team' => $team,
        'switchableTeams' => $switchableTeams,
        'userIsModerator' => $userIsModerator,
        'userCanAddRoute' => $userCanAddRoute,
    ])

    <ul id="team_tabs" class="team_tabs nav flex-nowrap" role="tablist">
        @foreach($tabs as $index => $tab)
            <li class="nav-item" role="presentation">
                <a id="{{ $tab['target'] }}_tab" class="team_tab {{ $index === 0 ? 'active' : '' }}"
                   data-bs-toggle="tab" href="#{{ $tab['target'] }}" role="tab"
                   aria-controls="{{ $tab['target'] }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}">
                    {{ $tab['text'] }}
                    @isset($tab['count'])
                        <span class="team_tab_count">{{ $tab['count'] }}</span>
                    @endisset
                </a>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        @include('team.edittabs.overview', [
            'team' => $team,
            'teamOverview' => $teamOverview,
            'inlineId' => $overviewInlineId,
            'userCanAddRoute' => $userCanAddRoute,
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
        ])
        @include('team.edittabs.routes', [
            'inlineId' => $routesTableInlineId,
            'runSheetInlineId' => $runSheetInlineId,
            'overviewInlineId' => $overviewInlineId,
            'hasRoutes' => $visibleRouteCount > 0,
            'dungeonRouteCollections' => $dungeonRouteCollections,
            'dungeonRouteCollectionTileContents' => $dungeonRouteCollectionTileContents,
            'team' => $team,
            'teamOverview' => $teamOverview,
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
            'userCanAddRoute' => $userCanAddRoute,
            'routePickerId' => $routePickerId,
        ])
        @include('team.edittabs.members', [
            'team' => $team,
            'userIsModerator' => $userIsModerator,
            'userHasAdFreeTeamMembersPatreonBenefit' => $userHasAdFreeTeamMembersPatreonBenefit,
            'userAdFreeTeamMembersRemaining' => $userAdFreeTeamMembersRemaining,
            'userAdFreeTeamMembersMax' => $userAdFreeTeamMembersMax,
        ])

        @if($userIsModerator)
            @include('team.edittabs.settings', [
                'team' => $team,
                'lineups' => $lineups,
                'copyableRouteCounts' => $copyableRouteCounts,
                'overviewInlineId' => $overviewInlineId,
                'routePublishingTableInlineId' => $routePublishingTableInlineId,
            ])
        @endif
    </div>

    @include('team.edit.invite', [
        'team' => $team,
        'userIsModerator' => $userIsModerator,
    ])
@endsection
