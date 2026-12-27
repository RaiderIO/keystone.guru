@inject('seasonService', 'App\Service\Season\SeasonService')
<?php

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Service\Expansion\ExpansionData;
use Illuminate\Support\Collection;

/** This is the display of affixes when selecting them when creating a new route */

/**
 * @var DungeonRoute                   $dungeonroute
 * @var array<int, int>                $defaultSelected
 * @var string|null                    $dungeonSelector
 * @var string                         $seasonalIndexId
 * @var Collection<int, Affix>         $affixes
 * @var Collection<int, ExpansionData> $expansionsData
 * @var Collection<int, AffixGroup>    $allAffixGroups
 * @var Collection<int, AffixGroup>    $currentAffixes
 * @var array<string, int>             $dungeonExpansions
 * @var Season                         $currentSeason
 * @var Season|null                    $nextSeason
 * @var Collection<int, AffixGroup>    $affixGroups
 */
// If route was set, initialize with the affixes of the current route so that the user may adjust its selection
if (isset($dungeonroute)) {
    $defaultSelected     = $dungeonroute->affixGroups->pluck(['affix_group_id'])->toArray();
    $defaultExpansionKey = $dungeonroute->dungeon->expansion->key;
} // Fill it by default with the current week's affix group for the current user
elseif (empty($defaultSelected)) {
    $defaultSelected = $currentAffixes->pluck(['id'])->values();
}

$names           ??= true;
$id              ??= 'route_select_affixes';
$inputName       ??= $id;
$seasonalIndexId ??= 'seasonal_index';
$presetsId       = sprintf('%s_presets', $id);

// An existing route stays in its own season, also when its dungeon is part of a newer one. DungeonRouteSaveService takes
// the same season
$routeSeason = isset($dungeonroute)
    ? $dungeonroute->getSeasonWithAffixGroups()
        ?? $seasonService->getUpcomingSeasonForDungeon($dungeonroute->dungeon)
        ?? $seasonService->getMostRecentSeasonForDungeon($dungeonroute->dungeon)
    : null;
$routeAffixGroups = $routeSeason !== null ? $dungeonroute->getSelectableAffixGroups($routeSeason) : null;

$allAffixGroupsWithSeasons = $routeAffixGroups ?? $allAffixGroups
    ->merge($currentSeason->affixGroups)
    ->merge($nextSeason !== null ? $nextSeason->affixGroups : collect());
?>

@include('common.general.inline', ['path' => 'common/group/affixes', 'options' => [
    'dungeonroute'          => $dungeonroute ?? null,
    'selectSelector'        => '#' . $id,
    'dungeonSelector'       => $dungeonSelector,
    'defaultSelected'       => $defaultSelected,
    'allAffixGroups'        => $allAffixGroups,
    'dungeonExpansions'     => $dungeonExpansions,
    'currentAffixes'        => $currentAffixes,
    'currentSeason'         => $currentSeason,
    'nextSeason'            => $nextSeason,
    'routeAffixGroups'      => $routeAffixGroups?->map(static fn(AffixGroup $affixGroup): array => $affixGroup->only(['id', 'seasonal_index'])),
    'seasonalIndexSelector' => sprintf('#%s', $seasonalIndexId),
    'presetsSelector'       => sprintf('#%s .presets', $presetsId),
]])

<?php // @formatter:off ?>
<div class="mb-3">
    {{ html()->multiselect(sprintf('%s[]', $inputName), $allAffixGroupsWithSeasons->pluck('id', 'id'))->id($id)->class('form-control affixselect d-none') }}
    <div id="{{ $id }}_list_custom" class="affix_list col-lg-12">
        @if($routeAffixGroups !== null)
            @foreach($routeAffixGroups as $affixGroup)
                @include('common.group.affixrow', ['affixGroup' => $affixGroup, 'season' => $routeSeason, 'expansionKey' => $routeSeason->expansion->key])
            @endforeach
        @else
            @if($nextSeason !== null)
                @foreach($nextSeason->affixGroups as $affixGroup)
                    @include('common.group.affixrow', ['affixGroup' => $affixGroup, 'season' => $nextSeason, 'expansionKey' => $nextSeason->expansion->key])
                @endforeach
            @endif

            @foreach($expansionsData as $expansionData)
                @php($expansionSeason = $expansionData->getExpansionSeason())
                @foreach($expansionSeason->getAffixGroups()->getAllAffixGroups() as $affixGroup)
                    @include('common.group.affixrow', ['affixGroup' => $affixGroup, 'season' => $expansionSeason->getSeason(), 'expansionKey' => $expansionData->getExpansion()->key])
                @endforeach
            @endforeach
        @endif
    </div>
</div>

<div id="{{ $presetsId }}">
@foreach($expansionsData as $expansionData)
    @if($expansionData->getExpansionSeason()->isAwakened())
        @include('common.group.presets.awakened', [
            'id'           => $seasonalIndexId,
            'expansion'    => $expansionData->getExpansion(),
            'season'       => $expansionData->getExpansionSeason()->getSeason(),
            'dungeonroute' => $dungeonroute ?? null,
        ])
    @elseif($expansionData->getExpansionSeason()->isTormented())
        @include('common.group.presets.tormented', [
            'id'           => $seasonalIndexId,
            'expansion'    => $expansionData->getExpansion(),
            'season'       => $expansionData->getExpansionSeason()->getSeason(),
            'dungeonroute' => $dungeonroute ?? null,
        ])
    @endif
@endforeach
</div>
<?php // @formatter:on ?>
