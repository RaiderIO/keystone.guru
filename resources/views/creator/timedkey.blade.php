<?php

use App\Service\Creator\Dtos\CreatorTimedKey;

/**
 * The highest key a creator timed this season, with the character they chose to show and its Raider.IO profile.
 *
 * @var CreatorTimedKey $timedKey
 */

$userCharacter = $timedKey->userCharacter;
?>
<div class="creator_timed_key small">
    <span class="text-body-secondary">{{ __('view_creator.timedkey.highest_timed', ['level' => $timedKey->keyLevel]) }}</span>
    <a href="{{ $userCharacter->getRaiderIOProfileUrl() }}" target="_blank" rel="noopener"
       class="creator_timed_key_character"
       title="{{ __('view_creator.timedkey.raiderio_profile', ['name' => $userCharacter->name]) }}">
        <span class="creator_timed_key_class rounded-circle border" aria-hidden="true"
              style="background-color: {{ $userCharacter->characterClass->color }}"></span>
        {{ $userCharacter->name }}
        <i class="fas fa-external-link-alt" aria-hidden="true"></i>
    </a>
</div>
