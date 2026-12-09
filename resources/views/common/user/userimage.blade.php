<?php
/**
 * @var User    $user
 * @var boolean $showAnonIcon
 */
?>

@isset($user->iconFile)
    <img class="user_icon"
         src="{{ $user->iconFile->getURL() }}"
         alt="{{ __('view_common.user.name.avatar_alt') }}"/>
@elseif($showAnonIcon)
    <i class="fas fa-user"></i>
@endisset

{{ $user->name }}
