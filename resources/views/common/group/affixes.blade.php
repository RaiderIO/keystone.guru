<?php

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
 * @var Collection<int, ExpansionData> $expansionsData
 * @var Collection<int, string|null>   $presetExpansions     Expansion key per dungeon id
 * @var Collection<int, int>           $dungeonSeasonIds     Season id per dungeon id
 * @var Collection<int, Season>        $seasons
 * @var Collection<int, int|null>      $defaultAffixGroupIds Affix group id per season id
 */
// If route was set, initialize with the affixes of the current route so that the user may adjust its selection.
// Otherwise the inline code selects the current week's affix group of the dungeon that is selected
if (isset($dungeonroute)) {
    $defaultSelected     = $dungeonroute->affixGroups->pluck(['affix_group_id'])->toArray();
    $defaultExpansionKey = $dungeonroute->dungeon->expansion->key;
}

$teemingSelector ??= null;
$names           ??= true;
$id              ??= 'route_select_affixes';

$seasonOptions = $seasons->mapWithKeys(static fn(Season $season): array => [$season->id => [
    'id'                     => $season->id,
    'default_affix_group_id' => $defaultAffixGroupIds->get($season->id),
    'affix_groups'           => $season->getSelectableAffixGroups()->map(static fn(AffixGroup $affixGroup): array => [
        'id'             => $affixGroup->id,
        'seasonal_index' => $affixGroup->seasonal_index,
    ]),
]]);
$affixGroupIds = $seasons->flatMap(static fn(Season $season): Collection => $season->getSelectableAffixGroups()->pluck('id'));
?>

@include('common.general.inline', ['path' => 'common/group/affixes', 'options' => [
    'dungeonroute'          => $dungeonroute ?? null,
    'selectSelector'        => '#' . $id,
    'dungeonSelector'       => $dungeonSelector,
    'teemingSelector'       => $teemingSelector,
    'defaultSelected'       => $defaultSelected,
    'dungeonSeasonIds'      => $dungeonSeasonIds,
    'seasons'               => $seasonOptions,
    'presetExpansions'      => $presetExpansions,
    'seasonalIndexSelector' => '#seasonal_index',
]])

<?php // @formatter:off ?>
<div class="mb-3">
    {{ html()->multiselect($id . '[]', $affixGroupIds->combine($affixGroupIds))->id($id)->class('form-control affixselect d-none') }}
    <div id="{{ $id }}_list_custom" class="affix_list col-lg-12">
        @foreach($seasons as $season)
            @foreach($season->getSelectableAffixGroups() as $affixGroup)
                @include('common.group.affixrow', ['affixGroup' => $affixGroup, 'season' => $season, 'expansionKey' => $season->expansion->key])
            @endforeach
        @endforeach
    </div>
</div>

@foreach($expansionsData as $expansionData)
    @if($expansionData->getExpansionSeason()->isAwakened())
        @include('common.group.presets.awakened', [
            'expansion'    => $expansionData->getExpansion(),
            'season'       => $expansionData->getExpansionSeason()->getSeason(),
            'dungeonroute' => $dungeonroute ?? null,
        ])
    @elseif($expansionData->getExpansionSeason()->isTormented())
        @include('common.group.presets.tormented', [
            'expansion'    => $expansionData->getExpansion(),
            'season'       => $expansionData->getExpansionSeason()->getSeason(),
            'dungeonroute' => $dungeonroute ?? null,
        ])
    @endif
@endforeach
<?php // @formatter:on ?>
