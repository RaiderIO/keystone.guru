@inject('cacheService', 'App\Service\Cache\CacheServiceInterface')
<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;

/**
 * @var CacheServiceInterface $cacheService
 * @var DungeonRoute          $dungeonroute
 * @var array<string, mixed>  $__env
 * @var DungeonRouteAuthorCharacterPageResolver|null $authorCharacterResolver Without it the card shows nothing of the author's character.
 * @var boolean               $cache
 * @var boolean|null          $useFrontPageThumbnail
 * @var int|null              $titleHeadingLevel     Level of the title's heading, one below the page's heading above the card.
 */

$showDungeonImage      ??= false;
$useFrontPageThumbnail ??= false;
$titleHeadingLevel     ??= 4;
$authorCharacterResolver ??= null;
$authorTimedRun = $authorCharacterResolver?->getAuthorTimedRun($dungeonroute);
$authorScore    = $authorCharacterResolver?->getAuthorScore($dungeonroute);
$isAdmin          = Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
// Generate a unique string so each card on the page has a stable, unique id
$uniqueString = uniqid();
?>
<?php
$cacheFn = static function ()

use (
    $uniqueString,
    $dungeonroute,
    $authorTimedRun,
    $authorScore,
    $isAdmin,
    $useFrontPageThumbnail,
    $titleHeadingLevel,
    $__env
)

{
    $enemyForcesPercentage = $dungeonroute->getEnemyForcesPercentage();
    $enemyForcesWarning    = $dungeonroute->enemy_forces < $dungeonroute->getMappingVersionOrFail()->enemy_forces_required || $enemyForcesPercentage >= 105;
    // The map is demoted to a background texture: always a single image, never a carousel. Falls back
    // to the standard thumbnail when the thinner-lined front-page variant hasn't been generated yet.
    $backgroundUrl = $dungeonroute->has_thumbnail
        ? ($useFrontPageThumbnail ? $dungeonroute->getFrontPageThumbnails() : $dungeonroute->thumbnails)->first()?->getURL()
        : $dungeonroute->dungeon->getImageTransparentUrl();
    // favorites_count is only present when the route was loaded through the discover builders (withCount).
    // Weekly (Raider.IO) routes bypass those builders, so guard against a missing count.
    $favoritesCount = $dungeonroute->favorites_count ?? null;
    $ratingCount    = $dungeonroute->rating_count;
    ob_start();
    ?>
<div id="dungeonroute_card_poster_{{ $uniqueString }}"
     class="card_dungeonroute poster m-xl-1 mx-0 my-3"
     style="background-image: url('{{ $backgroundUrl }}');">
    <div class="d-flex flex-column h-100 poster_scrim">
        <div class="row g-0 p-2 poster_top">
            <div class="col">
                @if( !$dungeonroute->mappingVersion->isLatestForDungeon() )
                    <i class="fas fa-exclamation-triangle text-warning"
                       title="{{ __('view_common.dungeonroute.card.outdated_mapping_version') }}"
                       data-bs-toggle="tooltip"></i>
                @endif
            </div>
            <div class="col-auto">
                <button id="route_menu_button_{{ $dungeonroute->public_key }}"
                        class="btn btn-sm menu_actions_btn py-0"
                        data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-ellipsis-v"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end"
                     aria-labelledby="route_menu_button_{{ $dungeonroute->public_key }}">
                    <a class="dropdown-item" href="#" data-bs-toggle="modal"
                       data-bs-target="#userreport_dungeonroute_modal"
                       data-publickey="{{ $dungeonroute->public_key }}">
                        <i class="fas fa-flag"></i> {{ __('view_common.dungeonroute.card.report') }}
                    </a>
                    @if($isAdmin)
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item refresh_thumbnail"
                           data-publickey="{{ $dungeonroute->public_key }}">
                            <i class="fas fa-sync"></i> {{ __('view_common.dungeonroute.card.refresh_thumbnail') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex-fill"></div>

        <div class="row g-0 px-2 align-items-end poster_title_row">
            <div class="col">
                <h{{ $titleHeadingLevel }} class="h4 mb-0 title">
                    {{-- The title clamps to two lines (see discover.css); the attribute keeps the full text reachable --}}
                    <a href="{{ route('dungeonroute.view', ['dungeon' => $dungeonroute->dungeon, 'dungeonroute' => $dungeonroute, 'title' => $dungeonroute->getTitleSlug()]) }}"
                       title="{{ $dungeonroute->title }}">
                        {{ $dungeonroute->title }}
                    </a>
                </h{{ $titleHeadingLevel }}>
            </div>
            <div class="col-auto ps-2 poster_enemy_forces">
                @if( $enemyForcesWarning )
                    <span class="text-warning"><i class="fas fa-exclamation-triangle"></i></span>
                @else
                    <span class="text-success"><i class="fas fa-check-circle"></i></span>
                @endif
                {{ sprintf('%s%%', $enemyForcesPercentage) }}
            </div>
        </div>

        @if( $dungeonroute->level_min !== $dungeonroute->season?->key_level_min || $dungeonroute->level_max !== $dungeonroute->season?->key_level_max)
            <div class="row g-0 px-2 pt-1 poster_level">
                <div class="col">
                    @include('common.dungeonroute.level', [
                        'season' => $dungeonroute->season,
                        'levelMin' => $dungeonroute->level_min,
                        'levelMax' => $dungeonroute->level_max,
                        'minAnchorKeyLevelWidth' => 2,
                    ])
                </div>
            </div>
        @endif

        <?php // The footer is styled in discover.css as part of the dark-imagery object (bg-card-footer is near-transparent in lux) ?>
        <div class="row g-0 px-2 py-1 poster_footer">
            <div class="col">
                <div class="poster_author d-flex flex-wrap align-items-center column-gap-1">
                    @include('common.user.name', ['user' => $dungeonroute->author, 'link' => true, 'showAnonIcon' => false])
                    @includeWhen($authorScore !== null, 'common.user.raiderioscore', ['score' => $authorScore])
                </div>
                <div class="poster_social small">
                    @includeWhen($authorTimedRun !== null, 'common.dungeonroute.timedmark', ['authorTimedRun' => $authorTimedRun])
                    @if( $ratingCount > 0 )
                        <span class="poster_rating">
                            @include('common.dungeonroute.rating', ['count' => $ratingCount, 'rating' => (int) round($dungeonroute->rating)])
                        </span>
                    @endif
                    <span class="poster_views ms-1" data-bs-toggle="tooltip"
                          title="{{ sprintf(__('view_common.dungeonroute.poster.views'), $dungeonroute->views) }}">
                        <i class="fas fa-eye"></i> {{ abbreviateNumber($dungeonroute->views) }}
                    </span>
                    @if( $favoritesCount !== null )
                        <span class="poster_favorites ms-1" data-bs-toggle="tooltip"
                              title="{{ sprintf(__('view_common.dungeonroute.poster.favorites'), $favoritesCount) }}">
                            <i class="fas fa-heart"></i> {{ abbreviateNumber($favoritesCount) }}
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

    <?php
    return ob_get_clean();
};

if ($cache) {
    $currentUserLocale = app()->getLocale();
// Echo the result of this function
    echo $cacheService->rememberInHash(
        DungeonRoute::getCardCacheKey($dungeonroute->id),
        DungeonRoute::getCardCacheField($titleHeadingLevel === 4 ? 'poster' : sprintf('poster_h%d', $titleHeadingLevel), $currentUserLocale, 0, (int)$showDungeonImage, (int)$isAdmin, (int)$useFrontPageThumbnail, $authorCharacterResolver?->getCardVariant($dungeonroute)),
        $cacheFn,
        config('keystoneguru.view.common.dungeonroute.card.cache.ttl')
    );
} else {
    echo $cacheFn();
}
?>
