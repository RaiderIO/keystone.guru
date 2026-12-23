<?php

use App\Models\CharacterClass;
use App\Models\Creator\CreatorFollow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameServerRegion;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use Illuminate\Support\Collection;

/**
 * @var User                              $user
 * @var Collection<int, CharacterClass>   $allClasses
 * @var Collection<int, GameServerRegion> $allRegions
 * @var bool                              $creatorProfileActive
 * @var Collection<int, DungeonRoute>     $ownDungeonRoutes
 * @var array<int, int>                   $pinnedDungeonRouteIds
 * @var Collection<int, DungeonRouteCollection> $ownDungeonRouteCollections
 * @var array<int, int>                   $pinnedDungeonRouteCollectionIds
 * @var bool                              $battleNetCharactersActive
 * @var UserBattleNetAccount|null         $userBattleNetAccount
 * @var Collection<int, UserCharacter>    $userCharacters
 * @var bool                              $notificationsActive
 * @var array<string, array<string, bool>> $notificationPreferences
 * @var array<int, NotificationChannel>   $availableNotificationChannels
 * @var Collection<int, CreatorFollow>    $creatorFollows
 */

$user      = Auth::getUser();
$user->load(['teams', 'teams.members', 'teams.members.activePatreonAdFreeGiveaway']);
$isOAuth   = $user->password === '';
$menuItems = [
    ['icon' => 'fa-user', 'text' => __('view_profile.edit.profile'), 'target' => '#profile'],
    ['icon' => 'fa-cog', 'text' => __('view_profile.edit.account'), 'target' => '#account'],
    ['icon' => 'fab fa-patreon', 'text' => __('view_profile.edit.patreon'), 'target' => '#patreon'],
];
if ($battleNetCharactersActive) {
    $menuItems[] = ['icon' => 'fab fa-battle-net', 'text' => __('view_profile.edit.battlenet'), 'target' => '#battlenet'];
}
// Optionally add this menu item
if (!$isOAuth) {
    $menuItems[] = ['icon' => 'fa-key', 'text' => __('view_profile.edit.change_password'), 'target' => '#change-password'];
}

if ($creatorProfileActive) {
    $user->load(['socialLinks', 'pinnedDungeonRoutes', 'pinnedDungeonRouteCollections']);
    $menuItems[] = ['icon' => 'fa-star', 'text' => __('view_profile.edit.creator'), 'target' => '#creator'];
    $menuItems[] = ['icon' => 'fa-user-check', 'text' => __('view_profile.edit.subscriptions'), 'target' => '#subscriptions'];
}

$menuItems[] = ['icon' => 'fa-plug', 'text' => __('view_profile.edit.api_tokens'), 'target' => '#api-tokens'];

if ($notificationsActive) {
    $menuItems[] = ['icon' => 'fa-bell', 'text' => __('view_profile.edit.notifications'), 'target' => '#notifications'];
}

$menuItems[] = ['icon' => 'fa-user-secret', 'text' => __('view_profile.edit.privacy'), 'target' => '#privacy'];
$menuItems[] = ['icon' => 'fa-flag', 'text' => __('view_profile.edit.reports'), 'target' => '#reports'];

$headerTitle = sprintf(__('view_profile.edit.menu_title'), $user->name);
?>
@extends('layouts.sitepage', [
    'title' => __('view_profile.edit.title'),
    'showAds' => false,
    'menuItems' => $menuItems,
    'menuModelEdit' => $user,
])
@section('header-title', $headerTitle)

@include('common.general.inline', ['path' => 'profile/edit', 'options' => [
    'userReportsTableSelector' => '#profile_user_reports_table',
    'adFreeGiveawayTableSelector' => '#profile_ad_free_giveaway_table',
    'adFreeGiveawayCheckboxSelector' => '.ad_free_giveaway_checkbox',
    'echoColorSelector' => '#echo_color',
    'classColorSelector' => '.profile_class_color',
    'publicProfileUrlSelector' => '#creator_public_profile_url',
    'publicProfileUrlCopyToClipboardSelector' => '#creator_public_profile_url_copy_to_clipboard',
    'subscriptionsTableSelector' => '#profile_subscriptions_table',
    'subscriptionsEmptySelector' => '#profile_subscriptions_empty',
    'subscriptionUnfollowSelector' => '.profile_subscription_unfollow',
    'battleNetUnlinkFormSelector' => '#profile_battlenet_unlink_form',
]])

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {
            // Code for base app
            var appCode = _inlineManager.getInlineCode('layouts/app');
            appCode._newPassword('#new_password');

            // Disabled since it's not shown by default and causes a JS error otherwise
            // $('#user_reports_table').DataTable({
            //     'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
            //
            //     })
            // });
        });
    </script>
@endsection

@section('content')
    <div class="tab-content">
        @include('profile.edittabs.profile', ['user' => $user])

        @include('profile.edittabs.account', ['user' => $user])

        @include('profile.edittabs.patreon', ['user' => $user])

        @if($battleNetCharactersActive)
            @include('profile.edittabs.battlenet', [
                'user' => $user,
                'allRegions' => $allRegions,
                'userBattleNetAccount' => $userBattleNetAccount,
                'userCharacters' => $userCharacters,
            ])
        @endif

        @if($creatorProfileActive)
            @include('profile.edittabs.creator', [
                'user' => $user,
                'ownDungeonRoutes' => $ownDungeonRoutes,
                'pinnedDungeonRouteIds' => $pinnedDungeonRouteIds,
                'ownDungeonRouteCollections' => $ownDungeonRouteCollections,
                'pinnedDungeonRouteCollectionIds' => $pinnedDungeonRouteCollectionIds,
            ])

            @include('profile.edittabs.subscriptions', ['creatorFollows' => $creatorFollows])
        @endif

        @if(!$isOAuth)
            @include('profile.edittabs.changepassword', ['user' => $user])
        @endif

        @include('profile.edittabs.apitokens', [
            'apiTokens' => $apiTokens,
            'selectableApiTokenScopes' => $selectableApiTokenScopes,
        ])

        @if($notificationsActive)
            @include('profile.edittabs.notifications', [
                'user' => $user,
                'notificationPreferences' => $notificationPreferences,
                'availableNotificationChannels' => $availableNotificationChannels,
            ])
        @endif

        @include('profile.edittabs.privacy', ['user' => $user])
    </div>
@endsection
