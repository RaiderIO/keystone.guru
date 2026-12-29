@inject('cacheService', 'App\Service\Cache\CacheServiceInterface')
<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/**
 * @var CacheServiceInterface                    $cacheService
 * @var DungeonRoute                              $dungeonroute
 * @var DungeonRouteAuthorCharacterPageResolver|null  $authorCharacterResolver Without it the card shows nothing of the author's character.
 * @var int|null                                  $rank Omitted from the row when null
 * @var array<string, mixed>                      $__env
 * @var bool                                      $cache
 * @var DungeonRouteEnemyForcesPageResolver|null  $pullForcesResolver Batches the per-pull enemy
 *      forces query for every card on the page instead of one per card - see leaderboard.blade.php.
 * @var Htmlable|null                             $footer What the page itself has to say about the route or can do with it.
 *      Rendered outside the cache.
 */

$authorCharacterResolver ??= null;
$authorTimedRun = $authorCharacterResolver?->getAuthorTimedRun($dungeonroute);
$authorScore    = $authorCharacterResolver?->getAuthorScore($dungeonroute);
$isAdmin           = Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
$pullForcesResolver ??= null;
$rank ??= null;
$footer ??= null;
?>
<?php
// The route-dependent HTML is cached per route; the rank is positional and therefore rendered outside the cache.
$cacheFn = static function () use (
    $dungeonroute,
    $authorTimedRun,
    $authorScore,
    $isAdmin,
    $__env,
    $pullForcesResolver,
) {
    $enemyForcesPercentage = $dungeonroute->getEnemyForcesPercentage();
    $enemyForcesWarning    = $dungeonroute->enemy_forces < $dungeonroute->getMappingVersionOrFail()->enemy_forces_required || $enemyForcesPercentage >= 105;
    $backgroundUrl         = $dungeonroute->has_thumbnail
        ? $dungeonroute->thumbnails->first()?->getURL()
        : $dungeonroute->dungeon->getImageTransparentUrl();
    $ratingCount = $dungeonroute->rating_count;
    // The favorites count is only present when the route was loaded with withCount('favorites'); never trigger a query
    $favoritesCount = $dungeonroute->favorites_count ?? null;
    // Enemy forces per pull, ordered by pull index - drives the "route fingerprint" bar graph. Resolved
    // lazily here (not via top-level @inject) so a cache hit never pays the container-resolution cost.
    // When a page-level resolver is provided, it batches this query across every card on the page.
    $pullForces = $pullForcesResolver !== null
        ? $pullForcesResolver->forRoute($dungeonroute)
        : app(DungeonRouteKillZoneServiceInterface::class)->getEnemyForcesPerKillZone($dungeonroute);
    // The key-level chip is only meaningful when the route deviates from the season's catch-all range
    $showLevel = $dungeonroute->level_min !== $dungeonroute->season?->key_level_min
        || $dungeonroute->level_max !== $dungeonroute->season?->key_level_max;
    // A route counts as "new" while it is within its first two weeks of being published
    /** @var Carbon|null $publishedAt */
    $publishedAt = $dungeonroute->published_at;
    $isNew       = $publishedAt?->greaterThan(Carbon::now()->subDays(14)) ?? false;
    ob_start();
    ?>
<div class="d-flex align-items-center flex-fill flex-wrap leaderboard_row_inner">
    <div class="leaderboard_thumbnail" style="background-image: url('{{ $backgroundUrl }}');"></div>
    <div class="leaderboard_main">
        <div class="leaderboard_title">
            <a href="{{ route('dungeonroute.view', ['dungeon' => $dungeonroute->dungeon, 'dungeonroute' => $dungeonroute, 'title' => $dungeonroute->getTitleSlug()]) }}">
                {{ $dungeonroute->title }}
            </a>
            @if( !$dungeonroute->mappingVersion->isLatestForDungeon() )
                <i class="fas fa-exclamation-triangle text-warning ms-1"
                   title="{{ __('view_common.dungeonroute.card.outdated_mapping_version') }}"
                   data-bs-toggle="tooltip"></i>
            @endif
            @includeWhen($authorTimedRun !== null, 'common.dungeonroute.timedmark', ['authorTimedRun' => $authorTimedRun])
            @if( $isNew )
                <span class="badge bg-success ms-1 leaderboard_new">{{ __('view_common.dungeonroute.cardrow.new') }}</span>
            @endif
        </div>
        <div class="leaderboard_author text-muted small">
            @include('common.user.name', ['user' => $dungeonroute->author, 'link' => true, 'showAnonIcon' => false])
            @includeWhen($authorScore !== null, 'common.user.raiderioscore', ['score' => $authorScore])
        </div>
    </div>
    <?php // Stats are ordered rarest -> always-present so the ever-present pull graph and views anchor the right edge ?>
    <div class="leaderboard_stats d-flex align-items-center text-muted small ms-auto">
        @if( $enemyForcesWarning )
            <span class="leaderboard_enemy_forces text-warning me-3">
                <i class="fas fa-exclamation-triangle"></i> {{ sprintf('%s%%', $enemyForcesPercentage) }}
            </span>
        @endif
        @if( $ratingCount > 0 )
            <span class="leaderboard_rating me-3">
                @include('common.dungeonroute.rating', ['count' => $ratingCount, 'rating' => (int) round($dungeonroute->rating)])
            </span>
        @endif
        @if( $favoritesCount > 0 )
            <?php // Tooltip on the inner content span, not the fixed-width slot, so it centers on the value ?>
            <span class="leaderboard_favorites me-3">
                <span data-bs-toggle="tooltip"
                      title="{{ sprintf(__('view_common.dungeonroute.cardrow.favorites'), $favoritesCount) }}">
                    <i class="fas fa-heart"></i> {{ abbreviateNumber($favoritesCount) }}
                </span>
            </span>
        @endif
        @if( $showLevel )
            <span class="leaderboard_level_chip me-3">
                {{ $dungeonroute->level_min === $dungeonroute->level_max
                    ? sprintf('+%d', $dungeonroute->level_min)
                    : sprintf('+%d – +%d', $dungeonroute->level_min, $dungeonroute->level_max) }}
            </span>
        @endif
        @include('common.dungeonroute.pullgraph', [
            'pullForces'  => $pullForces,
            'chartHeight' => 22,
            // Inherits the stats cluster's muted text color, so the bars stay visible in every theme
            'fill'        => 'currentColor',
            'bossFill'    => 'rgba(240, 180, 60, 0.9)',
            'graphClass'  => 'leaderboard_pull_graph me-3',
            'tooltipKey'  => 'view_common.dungeonroute.cardrow.pulls',
        ])
        <span class="leaderboard_views">
            <span data-bs-toggle="tooltip"
                  title="{{ sprintf(__('view_common.dungeonroute.cardrow.views'), $dungeonroute->views) }}">
                <i class="fas fa-eye"></i> {{ abbreviateNumber($dungeonroute->views) }}
            </span>
        </span>
    </div>
    <div class="leaderboard_actions">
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
    <?php
    return ob_get_clean();
};
?>
<div class="card_dungeonroute leaderboard_row d-flex align-items-center">
    @if($rank !== null)
        <div class="leaderboard_rank text-secondary text-end">{{ $rank }}</div>
    @endif
    <?php
    if ($cache) {
        $currentUserLocale = app()->getLocale();
        echo $cacheService->rememberInHash(
            DungeonRoute::getCardCacheKey($dungeonroute->id),
            DungeonRoute::getCardCacheField('row', $currentUserLocale, 0, 0, (int)$isAdmin, 0, $authorCharacterResolver?->getCardVariant($dungeonroute)),
            $cacheFn,
            config('keystoneguru.view.common.dungeonroute.card.cache.ttl'),
        );
    } else {
        echo $cacheFn();
    }
?>
    @if($footer !== null)
        <div class="leaderboard_footer">{{ $footer }}</div>
    @endif
</div>
