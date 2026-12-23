<?php

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorTimedPageResolver;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, DungeonRoute>|Collection<string, Collection<int, DungeonRoute>> $dungeonroutes
 * @var AffixGroup|null                                                                 $affixgroup
 * @var AffixGroup|null                                                                 $currentAffixGroup
 * @var array<string, mixed>                                                            $__env
 * @var DungeonRouteAuthorTimedPageResolver|null                                        $authorTimedResolver Built here when the page has no other cards.
 * @var bool|null                                                                       $showDungeonImage
 * @var bool|null                                                                       $cache
 * @var bool|null                                                                       $useFrontPageThumbnail
 * @var int|null                                                                        $titleHeadingLevel Level of each poster card's title heading.
 * @var string                                                                          $orientation
 * @var Collection<integer, array<string, string>>                                      $headers
 */

$cols                  ??= 1;
$showDungeonImage      ??= false;
$affixgroup            ??= null;
$currentAffixGroup     ??= null;
$cache                 ??= true;
$orientation           ??= 'poster';
$cardHeaders           ??= collect();
$useFrontPageThumbnail ??= false;
$titleHeadingLevel     ??= 4;
/** @var Collection<int, DungeonRoute> $allDungeonRoutes */
$allDungeonRoutes = $dungeonroutes->first() instanceof Collection ? $dungeonroutes->flatten(1) : $dungeonroutes;
$authorTimedResolver ??= new DungeonRouteAuthorTimedPageResolver(
    app(UserCharacterBestRunRepositoryInterface::class),
    $allDungeonRoutes,
    app(RequestViewContextInterface::class)->isBattleNetCharactersActive(),
);

$renderedDungeonRouteCount = 0;
$i                         = 0;

// @formatter:off
$renderDungeonRouteCollection = static function (Collection $collection, ?string $header = null) use ($cols, $affixgroup, $currentAffixGroup, $showDungeonImage, $cache, $orientation, $__env, &$renderedDungeonRouteCount, $cardHeaders, $useFrontPageThumbnail, $titleHeadingLevel, $authorTimedResolver) {
    /** @var Collection<int, DungeonRoute> $collection */
    $count = $collection->count();
    if( $count > 0 && $header !== null ) { ?>
    <div class="row g-0">
        <h4 class="col text-center">
            {{ $header }}
        </h4>
    </div>
   <?php
    }

    for ($i = 0; $i < (int)ceil($count / $cols); ++$i) { ?>
    <div class="row g-0">
        <?php for ($j = 0; $j < $cols; ++$j) {
        $dungeonRouteIndex = ($i * $cols) + $j;
        /** @var DungeonRoute $dungeonroute */
        $dungeonroute = $collection->get($dungeonRouteIndex);
        ?>
        <div class="col-xl-{{ 12 / $cols }}">
            @if($dungeonroute !== null)
                @if($cardHeaders->isNotEmpty())
                    @php($cardHeader = $cardHeaders->get($dungeonroute->id))
                    <a href="{{ $cardHeader['link'] }}" class="d-block mb-2 mt-3">
                        <h5>
                            {{ $cardHeader['text'] }}
                        </h5>
                    </a>
                @endif
                <?php
                    $view = match($orientation) {
                        'horizontal_row' => 'common.dungeonroute.cardhorizontalrow',
                        'horizontal' => 'common.dungeonroute.cardhorizontal',
                        'poster' => 'common.dungeonroute.cardposter',
                        default => throw new InvalidArgumentException("Invalid orientation: $orientation")
                    }
                ?>
                @include($view, [
                    'dungeonroute' => $dungeonroute,
                    'currentAffixGroup' => $currentAffixGroup,
                    'tierAffixGroup' => $affixgroup,
                    'showDungeonImage' => $showDungeonImage,
                    'cache' => $cache,
                    'useFrontPageThumbnail' => $useFrontPageThumbnail,
                    'titleHeadingLevel' => $titleHeadingLevel,
                    'authorTimedResolver' => $authorTimedResolver,
                ])
                @php($renderedDungeonRouteCount++)
            @endif
        </div>
        <?php }
     ?>
    </div>
<?php }
}; ?>

@if(!$dungeonroutes->isEmpty())
    <?php
    // If it's grouped by something, add a loop
    if( $dungeonroutes->first() instanceof Collection ){
        /** @var Collection<string, Collection<int, DungeonRoute>> $groupedDungeonRoutesCollection */
        $groupedDungeonRoutesCollection = $dungeonroutes;
        foreach($groupedDungeonRoutesCollection as $header => $groupedDungeonRoutes ) {
            $renderDungeonRouteCollection($groupedDungeonRoutes, $header);
        }
    } else {
        $renderDungeonRouteCollection($dungeonroutes);
    }
    ?>
@endif

@if($renderedDungeonRouteCount === 0)
    <div class="row g-0">
        <div class="col-xl text-center">
            {{ __('view_common.dungeonroute.cardlist.no_dungeonroutes') }}
        </div>
    </div>
@endif

<?php
// @formatter:om
?>
