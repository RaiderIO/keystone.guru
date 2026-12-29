<?php

use App\Models\Team;

/**
 * The icon of a team, or a stand-in of the same size. The name of the team is always next to it.
 *
 * @var Team   $team
 * @var string $classes
 */
$classes ??= '';
?>
@isset($team->iconFile)
    <img src="{{ $team->iconFile->getURL() }}" alt="" class="team_icon {{ $classes }}"/>
@else
    <span class="team_icon team_icon_none {{ $classes }}" aria-hidden="true"><i class="fas fa-users"></i></span>
@endisset
