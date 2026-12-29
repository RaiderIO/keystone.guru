<?php

use App\Service\View\RequestViewContextInterface;
use App\Models\WalkGraph\WalkGraphLayerStyle;
use App\Logic\MapContext\Map\MapContextBase;
use App\Logic\MapContext\Map\MapContextDungeonExplore;
use App\Logic\MapContext\Map\MapContextDungeonRoute;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\LiveSession\LiveSession;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Pennant\Feature;

/**
 * @var User|null                  $user
 * @var MapContextBase             $mapContext
 * @var Dungeon                    $dungeon
 * @var Floor                      $floor
 * @var Season|null                $season              Used for heatmap
 * @var MappingVersion             $mappingVersion
 * @var DungeonRoute|null          $dungeonroute
 * @var LiveSession|null           $liveSession
 * @var string|null                $headerTitle
 * @var bool|null                  $admin
 * @var bool|null                  $embed
 * @var string|null                $embedStyle
 * @var bool|null                  $edit
 * @var bool|null                  $canvasEnemyRendererAllowed Whether this page may draw its enemies on canvas
 * @var string|null                $walkGraphLayerStyle        How this page draws the walk graph layer, null to not offer it
 * @var array<string, mixed>       $show
 * @var array<string, mixed>|null  $controlOptions
 * @var bool                       $adFree
 * @var string|null                $mapBackgroundColor
 * @var MapFacadeStyle|null        $mapFacadeStyle
 * @var string                     $assetsBaseUrl
 * @var string                     $tilesBaseUrl
 * @var array<string, mixed>|null  $parameters
 * @var Collection<string, string> $dungeonContextLinks
 * @var Collection<int, Floor>|null $floorSwitchFloors      The floors to offer in the floor switch, instead of the default ones
 * @var string|null                $mappingFacadeToggleUrl The mapping version editor page in the other facade style
 */

$user = Auth::user();
// Load the roles so we can use role-based checks in the JS
$user?->load(['roles'])
    ->makeVisible([
        'roles',
        'map_facade_style'
    ]);
$user?->setRelation('roles', $user->roles->map(fn($role) => $role->makeHidden([
    'id',
    'pivot',
    'created_at',
    'updated_at'
])));

$headerTitle         ??= null;
$season              ??= null;
$isAdmin             = isset($admin) && $admin;
$embed               = isset($embed) && $embed;
$embedStyle          ??= '';
$edit                = isset($edit) && $edit;
$canvasEnemyRenderer = ($canvasEnemyRendererAllowed ?? false) && !$edit && !$isAdmin;
$walkGraphLayerStyle = is_string($walkGraphLayerStyle ?? null) ? WalkGraphLayerStyle::tryFrom($walkGraphLayerStyle)?->value : null;
$mapClasses          ??= '';
$dungeonroute        ??= null;
// The inline map JS reads affixes (and the setup/has_thumbnail appends) off the serialized route
$dungeonroute?->loadMissing(['affixes']);
$liveSession         ??= null;
$mapBackgroundColor  ??= null;
$controlOptions      ??= [];
$parameters          ??= [];
$dungeonContextLinks ??= null;

$developerEntries = [];
if ($dungeonroute !== null && $isUserAdmin) {
    $developerEntries = [
        [
            'modal'       => '#edit_route_admin_settings_modal',
            'modalTab'    => '#dungeon_route_info_tab',
            'fa'          => 'fas fa-info-circle',
            'text'        => __('view_common.modal.routeadminsettings.dungeon_route_info'),
            'description' => __('view_common.layout.header.dev_route_info_description'),
        ],
        [
            'modal'       => '#edit_route_admin_settings_modal',
            'modalTab'    => '#combatlog_info_tab',
            'fa'          => 'fas fa-scroll',
            'text'        => __('view_common.modal.routeadminsettings.combatlog_info'),
            'description' => __('view_common.layout.header.dev_combatlog_info_description'),
        ],
        [
            'route'       => route('admin.floor.edit.mapping', [
                'dungeon'         => $dungeonroute->dungeon,
                'floor'           => $dungeonroute->dungeon->floors->first(),
                'mapping_version' => $dungeonroute->mapping_version_id,
            ]),
            'fa'          => 'fas fa-cog',
            'text'        => __('view_common.modal.routeadminsettings.edit_mapping_version'),
            'description' => __('view_common.layout.header.dev_mapping_version_description'),
        ],
    ];
}

// Ensure default values for showing/hiding certain elements
$show['controls']              ??= [];
$show['controls']['enemyInfo'] ??= true;
$show['controls']['pulls']     ??= true;
// This controls whether heatmaps are shown at all
$show['controls']['heatmapSearch'] ??= false;
// This allows you to show heatmaps, but not the sidebar to influence them. You'll have to do that through parameters then.
$show['controls']['heatmapSearchSidebar'] ??= true;
$show['controls']['enemyForces']          = $show['controls']['pulls'] && ($show['controls']['enemyForces'] ?? true);
$show['controls']['draw']                 ??= false;
$show['controls']['view']                 ??= false;
$show['controls']['dungeonDifficulties']  ??= [];
$show['controls']['present']                       ??= false;
$show['controls']['live']                          ??= false;
$show['controls']['combatLogRouteEnemyFailures']   ??= false;
$show['controls']['combatLogRouteEnemyResolutions'] ??= false;

// Set the key to 'sandbox' if sandbox mode is enabled
$sandboxMode                      = isset($sandboxMode) && $sandboxMode;
$enemyDisplayType                 = Enemy::sanitizeDisplayType($_COOKIE['enemy_display_type'] ?? null);
$heatmapShowTooltips              = (bool)($_COOKIE['map_heatmap_show_tooltips'] ?? true);
$mapHeatmapShowOnTop              = (bool)($_COOKIE['map_heatmap_show_on_top'] ?? false);
$unkilledEnemyOpacity             = $_COOKIE['map_unkilled_enemy_opacity'] ?? '50';
$unkilledImportantEnemyOpacity    = $_COOKIE['map_unkilled_important_enemy_opacity'] ?? '80';
$defaultEnemyAggressivenessBorder = (int)($_COOKIE['map_enemy_aggressiveness_border'] ?? 0);
$mapFacadeStyle                   ??= app(RequestViewContextInterface::class)->getMapFacadeStyle();
$mapFacadeStyleForced             = app(RequestViewContextInterface::class)->isMapFacadeStyleForced();
$useFacade                        = $mapFacadeStyle === MapFacadeStyle::Facade;
$mapFacadeStyleForMappingVersion  = User::getMapFacadeStyleForFloor($mappingVersion, $floor, $mapFacadeStyle);


// Allow echo to be overridden
$echo           ??= Auth::check() && !$sandboxMode;
$zoomToContents ??= false;

// Show ads or not
$showAds ??= true;
// If this is an embedded route, do not show ads
if ($embed || $dungeonroute?->demo === true) {
    $showAds = false;
}

// No UI on the map
$noUI            = isset($noUI) && $noUI;
// The factor to multiply the killzone-path (pull-connection) line weight by (see dungeonroute.preview),
// so a small thumbnail render still reads as a route shape. Null on normal map viewing keeps the default.
$killZonePathWeightMultiplier = $killZonePathWeightMultiplier ?? null;
$gestureHandling = isset($gestureHandling) && $gestureHandling;
// Default zoom for the map
$defaultZoom    ??= 2;
$defaultZoomMax = config('keystoneguru.zoom_max_default');
// By default hidden elements
$hiddenMapObjectGroups ??= [];
// Show the attribution
$showAttribution = isset($showAttribution) && !$showAttribution ? false : true;

// Additional options to pass to the map when we're in an admin environment
$adminOptions = [];
if ($isAdmin) {
    $adminOptions = [
        // Display options for changing Teeming status for map objects
        'teemingOptions' => [
            [
                'key'         => '',
                'description' => __('view_common.maps.map.no_teeming')
            ],
            [
                'key'         => MapObjectTeeming::Visible->value,
                'description' => __('view_common.maps.map.visible_teeming')
            ],
            [
                'key'         => MapObjectTeeming::Hidden->value,
                'description' => __('view_common.maps.map.hidden_teeming')
            ],
        ],
        // Display options for changing Faction status for map objects
        'factions'       => [
            [
                'key'         => MapObjectFaction::Any->value,
                'description' => __('view_common.maps.map.any')
            ],
            [
                'key'         => MapObjectFaction::Alliance->value,
                'description' => __('factions.alliance')
            ],
            [
                'key'         => MapObjectFaction::Horde->value,
                'description' => __('factions.horde')
            ],
        ],
    ];
}

$floorSwitchFloors      ??= null;
$mappingFacadeToggleUrl ??= null;
$getFloorSwitchFloors = static fn() => $floorSwitchFloors ?? ($isAdmin ? $dungeon->floors() : $dungeon->floorsForMapFacade($mappingVersion, $useFacade, true)->active())
    ->displayOrdered()
    ->get();
?>
@include('common.general.inline', ['path' => 'common/maps/map', 'options' => array_merge([
    'embed' => $embed,
    'edit' => $edit,
    'readonly' => false, // May be set to true in the code though - but set a default here
    'sandbox' => $sandboxMode,
    'defaultEnemyDisplayType' => $enemyDisplayType,
    'defaultHeatmapShowTooltips' => $heatmapShowTooltips,
    'defaultHeatmapShowOnTop' => $mapHeatmapShowOnTop,
    'defaultUnkilledEnemyOpacity' => $unkilledEnemyOpacity,
    'defaultUnkilledImportantEnemyOpacity' => $unkilledImportantEnemyOpacity,
    'defaultEnemyAggressivenessBorder' => $defaultEnemyAggressivenessBorder,
    'mapFacadeStyle' => $mapFacadeStyle->value,
    'mapFacadeStyleForMappingVersion' => $mapFacadeStyleForMappingVersion->value,
    'mapFacadeStyleForced' => $mapFacadeStyleForced,
    'noUI' => $noUI,
    'killZonePathWeightMultiplier' => $killZonePathWeightMultiplier,
    'showControls' => $show['controls'],
    'gestureHandling' => $gestureHandling,
    'zoomToContents' => $zoomToContents,
    'hiddenMapObjectGroups' => $hiddenMapObjectGroups,
    'defaultZoom' => $defaultZoom,
    'defaultZoomMax' => $defaultZoomMax,
    'showAttribution' => $showAttribution,
    // The map script reads only these two; the whole model would also carry every loaded relation
    'dungeonroute' => isset($dungeonroute) ? [
        'affixes' => $dungeonroute->loadMissing('affixes')->affixes,
        'setup'   => $dungeonroute->setup,
    ] : null,
    'assetsBaseUrl' => $assetsBaseUrl,
    'tilesBaseUrl' => $tilesBaseUrl,
    'parameters' => $parameters,
    'floorId' => $floor->id,
    'npcCompendiumBaseUrl' => app(RequestViewContextInterface::class)->getCurrentUserGameVersion()->has_compendium ? route('npc.compendium.index', ['gameVersion' => app(RequestViewContextInterface::class)->getCurrentUserGameVersion()]) : null,
    'canvasEnemyRenderer' => $canvasEnemyRenderer,
    'walkGraphLayerStyle' => $walkGraphLayerStyle,
], $adminOptions)])

@section('lang-names', true)

@section('scripts')
    {{-- Make sure we don't override the scripts of the page this thing is included in --}}
    @parent

    @include('common.handlebars.groupsetup')
    @include('common.handlebars.affixgroups')

    @if(config('app.type') === 'local')
        <script src="{{ route('js.mapcontext.dungeon_data', [
                'dungeon' => $dungeon,
                'locale' => app()->getLocale(),
                't' => time()
            ]) }}" type="application/javascript"></script>
        <script src="{{ route('js.mapcontext.mapping_version_data', [
                'dungeon' => $dungeon,
                'mappingVersion' => $mappingVersion,
                'mapFacadeStyle' => $mapFacadeStyleForMappingVersion->value,
                't' => time()
            ]) }}" type="application/javascript"></script>
        <script src="{{ route('js.mapcontext.static', [
                'locale' => app()->getLocale(),
                't' => time()
            ]) }}" type="application/javascript"></script>

    @else
        <script
            src="{{ ksgCompiledAsset(
                    sprintf('mapcontext/data/%s/%s.js',
                        $dungeon->slug,
                        app()->getLocale()
                    )) }}"
            type="application/javascript"></script>
        <script
            src="{{ ksgCompiledAsset(
                    sprintf('mapcontext/data/%s/%d/%s.js',
                        $dungeon->slug,
                        $mappingVersion->id,
                        $mapFacadeStyleForMappingVersion->value
                    )) }}"
            type="application/javascript"></script>
        <script
            src="{{ ksgCompiledAsset(
                    sprintf('mapcontext/static/%s.js',
                        app()->getLocale()
                    )) }}"
            type="application/javascript"></script>
    @endif

    @include('common.general.statemanager', [
        'echo' => $echo,
        'patreonBenefits' => $user?->getPatreonBenefits() ?? collect(),
        'userData' => $user,
        'mapContext' => $mapContext,
    ])
    <script>
        var dungeonMap;

        $(function () {
            let code = _inlineManager.getInlineCode('common/maps/map');

            // Expose the dungeon map in a global variable
            dungeonMap = code.getDungeonMap();
        });
    </script>

@endsection

@if(!$noUI)
    @if(isset($show['header']) && $show['header'])
        <nav id="map_header" class="map_fade_out">
            @include('common.layout.header', [
                'headerId' => false,
                'skipLinkTarget' => 'map',
                'showDungeonContext' => !($mapContext instanceof MapContextDungeonRoute),
                'showGameVersionSelection' => false,
                'showExpansionNav' => false,
                'forceShrink' => true,
                'dungeonContextLinks' => $dungeonContextLinks,
                'developerEntries' => $developerEntries,
            ])
            @include('common.maps.controls.header', [
                'echo' => $echo,
                'edit' => $edit,
                'mapContext' => $mapContext,
                'dungeon' => $dungeon,
                'floor' => $floor,
                'headerTitle' => $headerTitle,
                'dungeonroute' => $dungeonroute,
                'liveSession' => $liveSession,
                'mappingVersion' => $mappingVersion,
            ])
        </nav>
        {{-- Publishes --ksg-header-height for elements positioned below the header (route sidebar) --}}
        @include('common.general.inline', ['path' => 'common/general/siteheader'])
    @endif

    @if(isset($show['controls']['draw']) && $show['controls']['draw'])
        @include('common.maps.controls.draw', [
            'isAdmin' => $isAdmin,
            'floors' => $getFloorSwitchFloors(),
            'selectedFloorId' => $floor->id,
            'isMobile' => $isMobile,
            'showAds' => $showAds && !$adFree,
            'facadeEnabled' => $mappingVersion->facade_enabled,
            'mappingFacadeToggleUrl' => $mappingFacadeToggleUrl,
            'useFacade' => $useFacade,
        ])
    @elseif(isset($show['controls']['liveSession']) && $show['controls']['liveSession'])
        @include('common.maps.controls.livesession', [
            'isAdmin' => $isAdmin,
            'floors' => $getFloorSwitchFloors(),
            'selectedFloorId' => $floor->id,
            'dungeonroute' => $dungeonroute,
            'isMobile' => $isMobile,
            'showAds' => $showAds && !$adFree,
        ])
    @elseif(isset($show['controls']['view']) && $show['controls']['view'])
        @include('common.maps.controls.view', [
            'isAdmin' => $isAdmin,
            'floors' => $getFloorSwitchFloors(),
            'selectedFloorId' => $floor->id,
            'dungeonroute' => $dungeonroute,
            'isMobile' => $isMobile,
            'showAds' => $showAds && !$adFree,
            'facadeEnabled' => $mappingVersion->facade_enabled,
            'dungeonDifficulties' => $show['controls']['dungeonDifficulties'],
        ])
    @elseif(isset($show['controls']['present']) && $show['controls']['present'])
        @include('common.maps.controls.present', [
            'isAdmin' => $isAdmin,
            'floors' => $getFloorSwitchFloors(),
            'selectedFloorId' => $floor->id,
            'dungeonroute' => $dungeonroute,
            'isMobile' => $isMobile,
        ])
    @endif

    @include('common.maps.controls.enemyworthlegend')

    @if(isset($show['controls']['pulls']) && $show['controls']['pulls'])
        @include('common.maps.controls.pulls', [
            'showAds' => $showAds && !$adFree,
            'edit' => $edit,
            'defaultState' => $show['controls']['pullsDefaultState'] ?? null,
            'hideOnMove' => $show['controls']['pullsHideOnMove'] ?? null,
            'embed' => $embed,
            'embedStyle' => $embedStyle,
            'dungeonroute' => $dungeonroute,
        ])
    @endif

    @if(isset($show['controls']['heatmapSearch']) && $show['controls']['heatmapSearch'])
        @include('common.maps.controls.heatmapsearch', array_merge($controlOptions['heatmapSearch'] ?? [], [
            'showAds' => $showAds && !$adFree,
            'showSidebar' => $show['controls']['heatmapSearchSidebar'] ?? true,
            'showDataSourceSnackbar' => $show['controls']['heatmapSearchShowDataSourceSnackbar'] ?? true,
            'defaultState' => $show['controls']['heatmapSearchDefaultState'] ?? null,
            'hideOnMove' => $show['controls']['heatmapSearchHideOnMove'] ?? null
        ]))
    @endif

    @if(isset($show['controls']['dungeonRouteSearch']) && $show['controls']['dungeonRouteSearch'])
        @include('common.maps.controls.dungeonroutesearch', array_merge($controlOptions['dungeonRouteSearch'] ?? [], [
            'showAds' => $showAds && !$adFree,
            'showSidebar' => $show['controls']['dungeonRouteSearchSidebar'] ?? true,
            'defaultState' => $show['controls']['dungeonRouteSearchDefaultState'] ?? null,
            'hideOnMove' => $show['controls']['dungeonRouteSearchHideOnMove'] ?? null
        ]))
    @endif


    @if(isset($show['controls']['combatLogRouteEnemyFailures']) && $show['controls']['combatLogRouteEnemyFailures'])
        @include('common.maps.controls.combatlogrouteenemyfailures', [
            'dungeon'                     => $dungeon,
            'mappingVersion'              => $mappingVersion,
            'mappingVersionFailureCounts' => $mappingVersionFailureCounts,
            'npcFailureCounts'            => $npcFailureCounts,
            'npcs'                        => $npcs,
        ])
    @endif

    @if(isset($show['controls']['combatLogRouteEnemyResolutions']) && $show['controls']['combatLogRouteEnemyResolutions'])
        @include('common.maps.controls.combatlogrouteenemyresolutions', [
            'dungeon'                        => $dungeon,
            'mappingVersion'                 => $mappingVersion,
            'mappingVersionResolutionCounts' => $mappingVersionResolutionCounts,
            'npcResolutionCounts'            => $npcResolutionCounts,
            'npcs'                           => $npcs,
        ])
    @endif

    @if(isset($show['controls']['raiderioKsgAttribution']) && $show['controls']['raiderioKsgAttribution'])
        @include('common.maps.controls.attribution')
    @endif
@endif


<main id="map" class="virtual-tour-element {{$mapClasses}}" data-position="auto"
      style="background-color: {{ $mapBackgroundColor === null ? 'inherit' : $mapBackgroundColor }}">

</main>
@if(!$noUI)

    {{--    @if(!$adFree && $showAds)--}}
    {{--        @if($isMobile)--}}
    {{--            @include('common.thirdparty.adunit', ['id' => 'map_footer', 'type' => 'footer'])--}}
    {{--        @endif--}}
    {{--    @endif--}}
    <footer class="fixed-bottom container p-0 snackbar_footer {{ !$adFree && $showAds ? 'ad_loaded' : '' }}">
        <div id="snackbar_container">

        </div>
        {{--        @if(!$adFree && $showAds)--}}
        {{--            @include('common.thirdparty.adunit', ['id' => 'map_footer', 'type' => 'footer', 'class' => 'map_ad_background', 'map' => true])--}}
        {{--        @endif--}}
    </footer>

        <?php
        /*
        So speedrun dungeons are such low traffic that this doesn't really matter anyways. But those routes already
        have to fight for height in the sidebar. This will only make it worse, so don't render this ad
        */ ?>
    {{--    @if(!$adFree && $showAds)--}}
    {{--        @if( $mapContext instanceof \App\Logic\MapContext\MapContextDungeonExplore )--}}
    {{--            <footer class="fixed-bottom container p-0 m-0 map_ad_unit_sidebar_right">--}}
    {{--                @include('common.thirdparty.adunit', ['id' => 'map_sidebar_right', 'type' => 'sidebar_map_right', 'class' => 'map_ad_background', 'map' => true])--}}
    {{--            </footer>--}}
    {{--        @elseif(!$dungeon->speedrun_enabled)--}}
    {{--            <footer class="fixed-bottom container p-0 m-0 me-2 map_ad_unit_footer_right">--}}
    {{--                @include('common.thirdparty.adunit', ['id' => 'map_footer_right', 'type' => 'footer_map_right', 'class' => 'map_ad_background', 'map' => true])--}}
    {{--            </footer>--}}
    {{--        @endif--}}
    {{--    @endif--}}



    @if($mapContext instanceof MapContextDungeonRoute || $mapContext instanceof MapContextDungeonExplore)
        @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
            @include('common.modal.userreport.dungeonroute', ['dungeonroute' => $dungeonroute])
        @endcomponent

        @component('common.general.modal', ['id' => 'enemy_details_modal', 'size' => 'xl'])
            @include('common.modal.enemydetails')
        @endcomponent
    @endisset
    @if($mapContext instanceof MapContextDungeonRoute)
        @component('common.general.modal', ['id' => 'dungeonroute_removed_modal', 'static' => true, 'showClose' => false])
            @include('common.modal.dungeonroute.removed', ['dungeonroute' => $dungeonroute])
        @endcomponent
    @endisset

    @if(!$noUI)
        @if(isset($show['header']) && $show['header'])
            @include('common.general.modallazy', ['targetView' => 'common.modal.createroute', 'id' => 'create_route_modal', 'size' => 'xl'])
        @endif
    @endif

    @if(isset($show['controls']['pulls']) && $show['controls']['pulls'] ||
        isset($show['controls']['heatmapSearch']) && $show['controls']['heatmapSearch'] ||
        isset($show['controls']['dungeonRouteSearch']) && $show['controls']['dungeonRouteSearch'])
        @component('common.general.modal', ['id' => 'map_settings_modal', 'size' => 'xl'])
            @include('common.modal.mapsettings', ['dungeonroute' => $dungeonroute, 'edit' => $edit])
        @endcomponent
    @endif
@endif
