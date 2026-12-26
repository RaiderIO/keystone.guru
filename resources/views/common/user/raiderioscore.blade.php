<?php

use App\Repositories\Database\Dtos\PublicCharacterScore;

/**
 * The Raider.IO Mythic+ score of the character a user shows publicly, linking to that character. Goes behind the user's
 * name. timedmark.ts shows its tooltip.
 *
 * @var PublicCharacterScore $score
 */
?>
<a class="raiderio_score badge" href="{{ $score->raiderIOProfileUrl }}" target="_blank" rel="noopener"
   style="color: {{ $score->color }}"
   aria-label="{{ __('view_common.user.raiderioscore.accessible_name', ['score' => $score->getRoundedScore()]) }}"
   title="{{ __('view_common.user.raiderioscore.tooltip') }}">{{ $score->getRoundedScore() }}</a>
