<?php

use App\Logic\Spell\DuplicateSpells\DuplicateSpellDifference;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;

/**
 * @var DuplicateSpellGroup $group
 */
$suggestion = $group->suggestion;
$reasons    = $suggestion === null ? [] : array_keys(array_filter([
    'last_of_npc' => isset($group->lastOfNpcIds[$suggestion->keptSpellId]),
    'cast_time'   => $group->undecidedSpells->every(
        static fn($spell): bool => ($spell->cast_time > 0) === ($spell->id === $suggestion->keptSpellId),
    ),
    'mdt' => $suggestion->isOnlyOneListedByMdt(),
]));
?>
@if($suggestion !== null)
    <p class="mb-2">
        <strong>{{ __('view_admin.tools.npc.duplicatespells.suggestion', ['id' => $suggestion->keptSpellId]) }}</strong>
        @foreach($reasons === [] ? ['says_most'] : $reasons as $reason)
            {{ __(sprintf('view_admin.tools.npc.duplicatespells.suggestion_reasons.%s', $reason)) }}
        @endforeach
        @foreach($suggestion->differencesBySpellId as $spellId => $differences)
            @if($differences === [])
                {{ __('view_admin.tools.npc.duplicatespells.other_adds_nothing', ['id' => $spellId]) }}
            @elseif(in_array(DuplicateSpellDifference::Ability, $differences, true))
                {{ __('view_admin.tools.npc.duplicatespells.other_ability', ['id' => $spellId]) }}
            @else
                {{ __('view_admin.tools.npc.duplicatespells.other_adds', [
                    'id'          => $spellId,
                    'differences' => collect($differences)
                        ->map(fn(DuplicateSpellDifference $difference): string => __(sprintf('view_admin.tools.npc.duplicatespells.differences.%s', $difference->value)))
                        ->join(', '),
                ]) }}
            @endif
        @endforeach
        @if($suggestion->isMissingFromMdt())
            {{ __('view_admin.tools.npc.duplicatespells.missing_from_mdt', ['ids' => implode(', ', $suggestion->mdtSpellIds)]) }}
        @endif
    </p>
@endif
