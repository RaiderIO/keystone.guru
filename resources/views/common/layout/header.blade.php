<?php

use App\Service\View\RequestViewContextInterface;
use App\Features\CreatorProfiles;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Pennant\Feature;

/**
 * @var GameVersion                  $currentUserGameVersion
 * @var Collection<int, GameVersion> $allGameVersions
 * @var Collection<int, Dungeon>     $gameVersionDungeons
 * @var Season|null                  $dungeonContextNextSeason
 * @var string|null                  $dungeonContextNextSeasonLink
 * @var bool                         $forceShrink
 * @var bool                         $showDungeonContext
 * @var bool                         $showGameVersionSelection
 * @var bool                         $showExpansionNav
 * @var Collection<string, string>   $dungeonContextLinks
 * @var Dungeon|null                 $dungeonContextSelectedDungeon Null when the saved dungeon is not in the list
 * @var Dungeon|null                 $dungeonContextOffSeasonDungeon The selected dungeon when the season's list leaves it out
 * @var string|null                  $dungeonContextMoreLink The full dungeon selection, when the list leaves dungeons out
 * @var string|false                 $headerId
 * @var string                       $skipLinkTarget The id of the element the skip link jumps to
 * @var array<int, array<string, mixed>> $developerEntries
 */

$showDungeonContext       ??= true;
// Map pages hide the game version selection row - it made the floating header too bulky
$showGameVersionSelection ??= true;
$showExpansionNav         ??= true;
$forceShrink              ??= false;
$dungeonContextLinks      ??= null;
// The map view passes false (not null - ??= would overwrite null) - its own #map_header wraps
// this include, and a stray #site_header would make siteheader.ts measure the wrong element.
$headerId                 ??= 'site_header';
$skipLinkTarget           ??= 'main_content';
$developerEntries         ??= [];
// Defense in depth for #3806 - GlobalComposer normally supplies this, but view composers are
// skipped entirely on paths ViewService::shouldLoadViewVariables() blacklists (e.g. /ajax/),
// so an HTML error view rendered for one of those paths would otherwise crash here.
$currentUserGameVersion   ??= app(RequestViewContextInterface::class)->getCurrentUserGameVersion();

// Resolved once and shared by the desktop dungeon-context strip and its mobile dropdown counterpart:
// explore, heatmap, the compendiums, search and discover all override these links so that picking a
// dungeon keeps you on the page type you were already on. Both selectors must honour that override.
$dungeonContextSelectedDungeon  ??= null;
$dungeonContextOffSeasonDungeon ??= null;
$dungeonContextMoreLink         ??= null;
$resolvedDungeonContextLinks    = null;
if ($showDungeonContext) {
    $resolvedDungeonContextLinks = $dungeonContextLinks ?? $gameVersionDungeons->mapWithKeys(fn(Dungeon $dungeon) => [
        $dungeon->key => route('dungeon.changecontext', [
            'dungeon' => $dungeon,
        ]),
    ]);

    // Pages build their links from the season's list, which leaves the off-season dungeon out
    if ($dungeonContextOffSeasonDungeon !== null && !$resolvedDungeonContextLinks->has($dungeonContextOffSeasonDungeon->key)) {
        $resolvedDungeonContextLinks = $resolvedDungeonContextLinks->union([
            $dungeonContextOffSeasonDungeon->key => route('dungeon.changecontext', [
                'dungeon' => $dungeonContextOffSeasonDungeon,
            ]),
        ]);
    }
}

$isActiveRoute = function (string $route, bool $strict = false) {
    // Check if the route that we're currently on is the same as the route in the nav
    // If so, show it as active
    $active    = null;
    $parsedUrl = (parse_url((string)$route));
    if (is_array($parsedUrl) && isset($parsedUrl['path'])) {
        $routePath = trim($parsedUrl['path'], '/');
        if ($strict ? Request::path() === $routePath : str_starts_with(Request::path(), $routePath)) {
            $active = 'active';
        }
    }

    return $active;
};

$routeEntries = [
    [
        'route'       => route('dungeonroutes.gameVersion', ['gameVersion' => $currentUserGameVersion]),
        'fa'          => 'fa fa-route',
        'text'        => __('view_common.layout.header.browse_routes'),
        'description' => __('view_common.layout.header.browse_routes_description'),
    ],
    [
        'route'       => route('dungeon.dungeonroute.search'),
        'fa'          => 'fas fa-search',
        'text'        => __('view_common.layout.header.find_routes'),
        'description' => __('view_common.layout.header.find_routes_description'),
    ],
];
if (Feature::active(CreatorProfiles::class)) {
    $routeEntries[] = [
        'route'       => route('creators.index'),
        'fa'          => 'fas fa-users',
        'text'        => __('view_common.layout.header.creators'),
        'description' => __('view_common.layout.header.creators_description'),
    ];
    $routeEntries[] = [
        'route'       => route('collection.browse'),
        'fa'          => 'fa fa-layer-group',
        'text'        => __('view_common.layout.header.collections'),
        'description' => __('view_common.layout.header.collections_description'),
    ];
}
$routeEntries[] = [
    'modal'       => '#create_route_modal',
    'fa'          => 'fas fa-plus',
    'text'        => __('view_common.layout.header.create_route'),
    'description' => __('view_common.layout.header.create_route_description'),
];

$dungeonEntries = [];
if ($currentUserGameVersion->key === GameVersion::GAME_VERSION_RETAIL) {
    $dungeonEntries[] = [
        'route'       => route('dungeon.heatmap.gameversion', ['gameVersion' => $currentUserGameVersion]),
        'fa'          => 'fas fa-fire text-danger',
        'text'        => __('view_common.layout.header.heatmaps'),
        'description' => __('view_common.layout.header.heatmaps_description'),
    ];
}
$dungeonEntries[] = [
    'route'       => route('dungeon.explore.gameversion', ['gameVersion' => $currentUserGameVersion]),
    'fa'          => 'fas fa-compass',
    'text'        => __('view_common.layout.header.explore'),
    'description' => __('view_common.layout.header.explore_description'),
];

// On a page of a game version's own (the Compendium, routes, explore) the Compendium links follow that game version
$compendiumGameVersion = request()->route('gameVersion');
if (is_string($compendiumGameVersion)) {
    $compendiumGameVersion = GameVersion::firstWhere('key', $compendiumGameVersion);
}
$compendiumGameVersion = $compendiumGameVersion instanceof GameVersion ? $compendiumGameVersion : $currentUserGameVersion;
$compendiumContextDungeon = app(RequestViewContextInterface::class)->getCurrentDungeonContext();
// The context dungeon is one of the visitor's own game version; on another version's page its index picks one
$compendiumContextDungeonShown = $compendiumGameVersion->id === $currentUserGameVersion->id;
$compendiumEntries        = [
    [
        'route'       => route('compendium.index', ['gameVersion' => $compendiumGameVersion]),
        'fa'          => 'fas fa-book-open',
        'text'        => __('view_common.layout.header.compendium_overview'),
        'description' => __('view_common.layout.header.compendium_overview_description'),
        'strict'      => true,
    ],
    [
        'route'       => ($compendiumContextDungeonShown ? route('npc.compendium.index.dungeon', ['gameVersion' => $compendiumGameVersion, 'dungeon' => $compendiumContextDungeon]) : route('npc.compendium.index', ['gameVersion' => $compendiumGameVersion])),
        'fa'          => 'fas fa-dragon',
        'text'        => __('view_common.layout.header.npc_compendium'),
        'description' => __('view_common.layout.header.npc_compendium_description'),
        'strict'      => true,
    ],
    [
        'route'       => ($compendiumContextDungeonShown ? route('spell.compendium.index.dungeon', ['gameVersion' => $compendiumGameVersion, 'dungeon' => $compendiumContextDungeon]) : route('spell.compendium.index', ['gameVersion' => $compendiumGameVersion])),
        'fa'          => 'fas fa-magic',
        'text'        => __('view_common.layout.header.spell_compendium'),
        'description' => __('view_common.layout.header.spell_compendium_description'),
        'strict'      => true,
    ],
    [
        'route'       => route('compendium.class.index', ['gameVersion' => $compendiumGameVersion]),
        'fa'          => 'fas fa-hat-wizard',
        'text'        => __('view_common.layout.header.class_compendium'),
        'description' => __('view_common.layout.header.class_compendium_description'),
        'strict'      => true,
    ],
    [
        'route'       => route('compendium.tuning.index', ['gameVersion' => $compendiumGameVersion]),
        'fa'          => 'fas fa-balance-scale',
        'text'        => __('view_common.layout.header.compendium_tuning'),
        'description' => __('view_common.layout.header.compendium_tuning_description'),
        'strict'      => true,
    ],
    [
        'route'       => route('compendium.activity.index', ['gameVersion' => $compendiumGameVersion]),
        'fa'          => 'fas fa-stream',
        'text'        => __('view_common.layout.header.compendium_activity'),
        'description' => __('view_common.layout.header.compendium_activity_description'),
        'strict'      => true,
    ],
];
?>
<a class="btn btn-accent visually-hidden-focusable skip_link" href="#{{ $skipLinkTarget }}">{{ __('view_common.layout.header.skip_to_content') }}</a>
<header @if($headerId !== false) id="{{ $headerId }}" @endif
        class="ksg-header {{ $forceShrink ? 'ksg-header--shrink ksg-header--shrink-forced' : '' }}">
@if($showGameVersionSelection || $showDungeonContext)
<div
    class="game_version_header navbar-first d-none d-lg-block
     {{ User::isThemeDark($theme) ? 'navbar-dark' : 'navbar-light' }}">
    <div class="container discover bg-dark rounded px-1">
        @if($showGameVersionSelection)
            <nav aria-label="{{ __('view_common.layout.header.game_versions') }}">
                <ul class="game_version_list">
                    @foreach ($allGameVersions as $gameVersion)
                        @include('common.gameversion.gameversionheader', [
                            'gameVersion' => $gameVersion,
                            'currentUserGameVersion' => $currentUserGameVersion,
                        ])
                    @endforeach
                </ul>
            </nav>
        @endif
        @if($showDungeonContext)
            <nav class="row g-0 dungeon_context_header"
                 aria-label="{{ __('view_common.layout.header.dungeon_context') }}">
                <div class="col">
                    @include('common.dungeon.list', [
                        'gameVersion' => $currentUserGameVersion,
                        'dungeons' => $gameVersionDungeons,
                        'colCount' => $gameVersionDungeons->count(),
                        'useAbbreviation' => true,
                        'selectable' => true,
                        // Only set when the next season is close enough to be advertised (#3761)
                        'nextSeason' => $dungeonContextNextSeason,
                        'nextSeasonLink' => $dungeonContextNextSeasonLink,
                        'offSeasonDungeon' => $dungeonContextOffSeasonDungeon,
                        'moreLink' => $dungeonContextMoreLink,
                        'moreImageUrl' => $dungeonContextMoreImageUrl,
                        'selected' => $dungeonContextSelectedDungeon?->key,
                        // "What's easy this week" ease tiers (archon.gg), resolved in HeaderComposer.
                        'easeTiers' => $dungeonContextEaseTiers ?? collect(),
                        'currentAffixGroup' => $dungeonContextCurrentAffixGroup ?? null,
                        'viewShares' => $dungeonContextViewShares ?? collect(),
                        'exclusiveDungeonIds' => $dungeonContextExclusiveDungeonIds ?? collect(),
                        'links' => $resolvedDungeonContextLinks,
                    ])
                </div>
            </nav>
        @endif
    </div>
</div>
@endif
<nav
    class="navbar navbar-second navbar-expand-lg
     {{ User::isThemeDark($theme) ? 'navbar-dark' : 'navbar-light' }}">
    <div class="container px-1 bg-header rounded">
        <a class="navbar-brand" href="/">
            <img src="{{ ksgAssetImage('logo/logo_and_text.webp') }}" alt="{{ config('app.name') }}"
                 height="44" width="200">
        </a>
        {{-- Deliberately outside the collapse: the dungeon context is the topmost, most prominent bar
             on desktop, so on mobile it stays one tap away rather than buried in the hamburger (#4097) --}}
        @if($showDungeonContext)
            <ul class="navbar-nav flex-row d-lg-none">
                <li class="nav-item dungeon_context_nav">
                    {{-- Named by its visible label plus a hidden verb, so the name a voice user sees is the name they can say --}}
                    <button type="button" class="nav-link dungeon_context_nav_toggle" id="dungeonContextToggle"
                            data-bs-toggle="offcanvas" data-bs-target="#dungeon_sheet" aria-controls="dungeon_sheet">
                        <span class="visually-hidden">{{ __('view_common.layout.nav.dungeoncontext.change_dungeon') }}</span>
                        <img class="dungeon_context_nav_icon" data-image-fallback alt=""
                             src="{{ $dungeonContextSelectedDungeon?->getImageUrl() ?? $currentUserGameVersion->expansion->getWallpaperUrl() }}"/>
                        <span class="dungeon_context_nav_label text-truncate">{{ $dungeonContextSelectedDungeon === null ? __('view_common.layout.nav.dungeoncontext.no_selection') : __($dungeonContextSelectedDungeon->abbreviation) }}</span>
                        <i class="fas fa-chevron-up dungeon_context_nav_caret" aria-hidden="true"></i>
                    </button>
                </li>
            </ul>
        @endif
        <div class="collapse navbar-collapse text-center text-lg-start order-2 order-lg-0" id="mainNavbar">
            <ul class="navbar-nav me-auto">
                @include('common.layout.nav.category', [
                    'id' => 'navCategoryRoutes',
                    'fa' => 'fa fa-route',
                    'text' => __('view_common.layout.header.category_routes'),
                    'entries' => $routeEntries,
                    'columns' => 1,
                    'isActiveRoute' => $isActiveRoute,
                ])
                @include('common.layout.nav.category', [
                    'id' => 'navCategoryDungeons',
                    'fa' => 'fas fa-dungeon',
                    'text' => __('view_common.layout.header.category_dungeons'),
                    'entries' => $dungeonEntries,
                    'columns' => 1,
                    'isActiveRoute' => $isActiveRoute,
                ])
                @if($compendiumGameVersion->has_compendium)
                    @include('common.layout.nav.category', [
                        'id' => 'navCategoryCompendium',
                        'fa' => 'fas fa-book-open',
                        'text' => __('view_common.layout.header.compendium'),
                        'entries' => $compendiumEntries,
                        'columns' => 2,
                        'isActiveRoute' => $isActiveRoute,
                    ])
                @endif
            </ul>
            <ul class="navbar-nav">
                @if($developerEntries !== [])
                    @include('common.layout.nav.category', [
                        'id' => 'navCategoryDeveloper',
                        'fa' => 'fas fa-toolbox',
                        'text' => __('view_common.layout.header.category_developer'),
                        'entries' => $developerEntries,
                        'columns' => 1,
                        'menuEnd' => true,
                        'isActiveRoute' => $isActiveRoute,
                    ])
                @endif
                <li class="nav-item px-2">
                    <a class="btn btn-accent" href="#"
                       data-bs-toggle="modal" data-bs-target="#create_route_modal">
                        <i class="fas fa-plus"></i> {{__('view_common.layout.header.create_route')}}
                    </a>
                </li>
                @unless($showDungeonContext)
                    <li class="nav-item d-lg-none">
                        @include('common.layout.nav.gameversions')
                    </li>
                @endunless
                @include('common.layout.nav.user')
            </ul>
        </div>
        {{-- Outside the collapse so the bell stays one tap away on mobile, where it sits beside the toggler
             ahead of the collapse; on desktop it follows the account menu in both position and tab order --}}
        <div class="d-flex align-items-center order-1 order-lg-0">
            @include('common.layout.nav.notifications')
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                    data-bs-target="#mainNavbar"
                    aria-controls="mainNavbar" aria-expanded="false"
                    aria-label="{{ __('view_common.layout.header.toggle_navigation_title') }}">
                <span class="navbar-toggler-icon"></span>
            </button>
        </div>
    </div>
</nav>
</header>
@if($showDungeonContext)
    @include('common.layout.nav.dungeoncontext', [
        'gameVersion' => $currentUserGameVersion,
        'dungeons' => $gameVersionDungeons,
        'selectedDungeon' => $dungeonContextSelectedDungeon,
        'links' => $resolvedDungeonContextLinks,
        'nextSeason' => $dungeonContextNextSeason,
        'nextSeasonLink' => $dungeonContextNextSeasonLink,
        'offSeasonDungeon' => $dungeonContextOffSeasonDungeon,
        'moreLink' => $dungeonContextMoreLink,
        'moreImageUrl' => $dungeonContextMoreImageUrl,
        'easeTiers' => $dungeonContextEaseTiers ?? collect(),
        'currentAffixGroup' => $dungeonContextCurrentAffixGroup ?? null,
        'exclusiveDungeonIds' => $dungeonContextExclusiveDungeonIds ?? collect(),
    ])
@endif
