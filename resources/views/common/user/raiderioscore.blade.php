<?php

use App\Service\UserCharacter\Dtos\PublicCharacterScore;

/**
 * The Raider.IO Mythic+ score of the character a user shows publicly, linking to that character. Goes behind the user's
 * name. timedmark.ts shows its tooltip.
 *
 * @var PublicCharacterScore $score
 */

$tooltip = $score->isOfPreviousSeason ? __('view_common.user.raiderioscore.tooltip_previous_season') : __('view_common.user.raiderioscore.tooltip');
?>
<a class="raiderio_score badge" href="{{ $score->raiderIOProfileUrl }}" target="_blank" rel="noopener"
   style="color: {{ $score->color }}"
   aria-label="{{ __('view_common.user.raiderioscore.accessible_name', ['score' => $score->getRoundedScore(), 'tooltip' => $tooltip]) }}"
   title="{{ $tooltip }}">{{ $score->getRoundedScore() }}</a>
