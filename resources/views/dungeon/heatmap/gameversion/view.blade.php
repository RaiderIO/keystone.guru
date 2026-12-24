<?php

use App\Logic\MapContext\Map\MapContextBase;
use App\Models\Affix;
use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Service\RaiderIO\RaiderIOSeasonSlug;
use App\Service\Season\Dtos\WeeklyAffixGroup;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * @var GameVersion                       $gameVersion
 * @var Dungeon                           $dungeon
 * @var Season|null                       $season
 * @var Season|null                       $requestedSeason         Null when the URL leaves the season to us
 * @var Floor                             $floor
 * @var MappingVersion                    $mappingVersion
 * @var string                            $title
 * @var MapContextBase                    $mapContext
 * @var int                               $keyLevelMin
 * @var int                               $keyLevelMax
 * @var int                               $itemLevelMin
 * @var int                               $itemLevelMax
 * @var int                               $playerDeathsMin
 * @var int                               $playerDeathsMax
 * @var Collection<int, Season>           $heatmapSeasons
 * @var Collection<int, Affix>            $featuredAffixes
 * @var Collection<int, WeeklyAffixGroup> $seasonWeeklyAffixGroups
 * @var Collection<int, Dungeon>          $gameVersionDungeons
 */
?>
@extends('layouts.map', ['custom' => true, 'footer' => false, 'header' => false, 'title' => $title])
@section('linkpreview')
    <?php
    $defaultDescription = sprintf(__('view_dungeonroute.view.linkpreview_default_description_heatmap'), __($dungeon->name))
    ?>
    @include('common.general.linkpreview', [
        'title' => sprintf(__('view_dungeonroute.view.linkpreview_title'), $title),
        'description' => $defaultDescription,
        'image' => $dungeon->getLinkPreviewImageUrl(),
    ])
@endsection

@section('content')
    <div class="wrapper">
        @include('common.maps.map', [
            'dungeon' => $dungeon,
            'season' => $season,
            'mappingVersion' => $mappingVersion,
            'floor' => $floor,
            'edit' => false,
            'echo' => false,
            'mapContext' => $mapContext,
            'show' => [
                'header' => true,
                'controls' => [
                    'view' => true,
                    'pulls' => false,
                    'heatmapSearch' => true,
                    'enemyInfo' => true,
                ],
            ],
            'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
                $dungeon->key => route('dungeon.heatmap.gameversion.view', array_filter([
                    'gameVersion' => $gameVersion,
                    'dungeon' => $dungeon,
                    'season' => $requestedSeason?->dungeons->contains('id', $dungeon->id) ? RaiderIOSeasonSlug::forSeason($requestedSeason) : null,
                ]))
            ]),
            'controlOptions' => [
                'heatmapSearch' => [
                    'keyLevelMin' => $keyLevelMin,
                    'keyLevelMax' => $keyLevelMax,
                    'itemLevelMin' => $itemLevelMin,
                    'itemLevelMax' => $itemLevelMax,
                    'playerDeathsMin' => $playerDeathsMin,
                    'playerDeathsMax' => $playerDeathsMax,
                    'heatmapSeasons' => $heatmapSeasons,
                    'featuredAffixes' => $featuredAffixes,
                    'seasonWeeklyAffixGroups' => $seasonWeeklyAffixGroups,
                ],
            ],
            'hiddenMapObjectGroups' => [
                'arrow',
                'brushline',
                'path',
                'killzone',
                'killzonepath',
                'floorunion',
                'floorunionarea',
                'playerposition',
            ],
        ])
    </div>
@endsection

