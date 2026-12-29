@extends('layouts.sitepage', [
    'headerTitleHidden' => true,
    'rootClass' => 'discover col-xl-8 offset-xl-2',
    'disableDefaultRootClasses' => true,
    'showLegalModal' => false,
    'title' => __('view_misc.affixes.title'),
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_misc.affixes.title'),
        'description' => __('view_misc.affixes.linkpreview_description'),
    ])
@endsection

@section('header-title', __('view_misc.affixes.title'))
<?php

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @var SeasonService                    $seasonService
 * @var SeasonAffixGroupServiceInterface $seasonAffixGroupService
 * @var AffixGroup|null                  $currentAffixGroup
 * @var AffixGroup|null                  $nextAffixGroup
 * @var array{thisweek: Collection<int, DungeonRoute>, nextweek: Collection<int, DungeonRoute>} $dungeonroutes
 * @var int                              $offset
 * @var Expansion                        $expansion
 * @var GameVersion                      $gameVersion
 * @var GameServerRegion                 $userOrDefaultRegion
 * @var bool                             $showPrevious
 * @var bool                             $showNext
 */

// One lookup for both panels together
$authorCharacterResolver = new DungeonRouteAuthorCharacterPageResolver(
    app(UserCharacterBestRunRepositoryInterface::class),
    app(UserCharacterScoreServiceInterface::class),
    $dungeonroutes['thisweek']->toBase()->concat($dungeonroutes['nextweek']),
    app(RequestViewContextInterface::class)->isBattleNetCharactersActive(),
);

$affixGroupsBySeason = collect();

foreach ($seasonAffixGroupService->getDisplayedAffixGroups($userOrDefaultRegion, $offset) as $affixGroupArr) {
    $affixGroup = $affixGroupArr['affix_group'];

    if (!$affixGroupsBySeason->has($affixGroup->season_id)) {
        $affixGroupsBySeason->put($affixGroup->season_id, collect());
    }

    /** @var Collection<int, array{date_start: Carbon, affix_group: AffixGroup}> $currentSeasonAffixGroups */
    $currentSeasonAffixGroups = $affixGroupsBySeason->get($affixGroup->season_id);
    $currentSeasonAffixGroups->push($affixGroupArr);
}
?>
@include('common.general.inline', ['path' => 'dungeonroute/discover/discover'])

<?php

try {
    ?>
@section('content')
    @include('dungeonroute.discover.wallpaper', ['expansion' => $expansion])

    <div class="discover_panel px-xl-2">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 card-title text-center">
                    {{ sprintf(__('view_misc.affixes.header'), __($userOrDefaultRegion->name)) }}
                </h2>
                @foreach ($affixGroupsBySeason as $seasonId => $affixGroups)
                    @include('misc.table.affixtable', [
                        'seasonService' => $seasonService,
                        'currentAffixGroup' => $currentAffixGroup,
                        'nextAffixGroup' => $nextAffixGroup,
                        'offset' => $offset,
                        'expansion' => $expansion,
                        'affixGroups' => $affixGroups,
                        'isNewSeason' => $loop->index !== 0
                    ])
                @endforeach
                <div class="row mt-2">
                    <div class="col">

                    </div>
                    <div class="col-auto">
                        <ul class="pagination" role="navigation">
                            @if($showPrevious)
                                <li class="page-item">
                                    <a class="page-link" href="{{ route('misc.affixes', ['offset' => $offset - 1]) }}">
                                        ‹ {{ __('view_misc.affixes.previous') }}
                                    </a>
                                </li>
                            @endif
                            @if($showNext)
                                <li class="page-item">
                                    <a class="page-link" href="{{ route('misc.affixes', ['offset' => $offset + 1]) }}">
                                        {{ __('view_misc.affixes.next') }} ›
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </div>
                </div>

            </div>
        </div>

        <div class="mt-4 text-center">
            <p>
                {{ sprintf(__('view_misc.affixes.updated_at'), '2025/Mar/20') }}
                <a href="https://mythicpl.us/" target="_blank" rel="noopener noreferrer">
                    https://mythicpl.us/ <i class="fas fa-external-link-alt"></i>
                </a>
            </p>
        </div>
    </div>

    <div class="discover">
        @if( !$adFree && !$isMobile)
            <div align="center" class="mt-4">
                @include('common.thirdparty.adunit', ['id' => 'site_middle_affixes', 'type' => 'header', 'reportAdPosition' => 'top-right'])
            </div>
        @endif

        @include('dungeonroute.discover.panel', [
            'gameVersion' => $gameVersion,
            'title' => __('view_misc.affixes.popular_routes_by_current_affixes'),
            'currentAffixGroup' => $currentAffixGroup,
            'affixgroup' => $currentAffixGroup,
            'dungeonroutes' => $dungeonroutes['thisweek'],
            'showMore' => false,
            'showDungeonImage' => true,
            'authorCharacterResolver' => $authorCharacterResolver,
        ])

        @if( !$adFree && !$isMobile)
            <div align="center" class="mt-4">
                @include('common.thirdparty.adunit', ['id' => 'site_middle_affixes', 'type' => 'header', 'reportAdPosition' => 'top-right'])
            </div>
        @endif

            <?php /* The next week's affix group is current for that week */ ?>
        @include('dungeonroute.discover.panel', [
            'gameVersion' => $gameVersion,
            'title' => __('view_misc.affixes.popular_routes_by_next_affixes'),
            'currentAffixGroup' => $nextAffixGroup,
            'affixgroup' => $nextAffixGroup,
            'dungeonroutes' => $dungeonroutes['nextweek'],
            'showMore' => false,
            'showDungeonImage' => true,
            'authorCharacterResolver' => $authorCharacterResolver,
        ])

        @if( !$adFree && !$isMobile)
            <div align="center" class="mt-4">
                @include('common.thirdparty.adunit', ['id' => 'site_middle_affixes', 'type' => 'header', 'reportAdPosition' => 'top-right'])
            </div>
        @endif
    </div>

    @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
        @include('common.modal.userreport.dungeonroute')
    @endcomponent
@endsection

    <?php
// @phpstan-ignore catch.neverThrown
} catch (Throwable $throwable) {
    Log::withContext([
        'user'              => Auth::id(),
        'url'               => request()->fullUrl(),
        'currentAffixGroup' => $currentAffixGroup?->id,
        'nextAffixGroup'    => $nextAffixGroup?->id,
        'offset'            => $offset,
        'expansion'         => $expansion->id,
        'gameServerRegion'  => $userOrDefaultRegion->id,
    ]);

    throw $throwable;
}
?>
