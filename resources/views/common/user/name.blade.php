<?php

use App\Models\Laratrust\Role;
use App\Models\User;

/**
 * @var User    $user
 * @var boolean $link
 * @var boolean $showAnonIcon
 * @var boolean $showRaiderIOStaffImage
 */

$link                   ??= false;
$showAnonIcon           ??= true;
$showRaiderIOStaffImage ??= true;
// hasRole() queries per user, also when the roles are eager loaded
$isRaiderIOStaff        = $showRaiderIOStaffImage && isset($user) && $user->loadMissingUnlessAutoloaded('roles')->roles->contains('name', Role::ROLE_INTERNAL_TEAM);
?>

@isset($user)
    @if ($link)
        @component('common.user.link', ['user' => $user, 'isRaiderIOStaff' => $isRaiderIOStaff])
            @includeWhen($isRaiderIOStaff, 'common.user.raideriostaffimage', ['user' => $user])
            @includeWhen(!$isRaiderIOStaff, 'common.user.userimage', ['user' => $user, 'showAnonIcon' => $showAnonIcon])
        @endcomponent
    @else
        @includeWhen($isRaiderIOStaff, 'common.user.raideriostaffimage', ['user' => $user])
        @includeWhen(!$isRaiderIOStaff, 'common.user.userimage', ['user' => $user, 'showAnonIcon' => $showAnonIcon])
    @endif
@endisset
