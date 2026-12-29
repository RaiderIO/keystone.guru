import {randomColor, isColorDark, hex2name, withoutAlpha} from './colorutil.ts';
import {filterHTML} from './util.ts';
import type {Floor} from '../types/mapping.d.ts';

// noinspection JSUnusedGlobalSymbols
// Filled in by setCookieDefaultAttributes(); readers pass this object to every Cookies.set()
export const cookieDefaultAttributes = {};

export function setCookieDefaultAttributes(attributes: object) {
    Object.assign(cookieDefaultAttributes, attributes);
}

// Environments
export const ENVIRONMENT_LOCAL = 'local';

// Themes
export const THEME_LUX = 'lux';
export const THEME_DARKLY = 'darkly';
export const THEME_XALATATH = 'vapor';

// Map object groups
export const MAP_OBJECT_GROUP_USER_MOUSE_POSITION = 'mouseposition';
export const MAP_OBJECT_GROUP_BRUSHLINE = 'brushline';
export const MAP_OBJECT_GROUP_ENEMY = 'enemy';
export const MAP_OBJECT_GROUP_ENEMY_PATROL = 'enemypatrol';
export const MAP_OBJECT_GROUP_ENEMY_PACK = 'enemypack';
export const MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT = 'enemyforcescheckpoint';
export const MAP_OBJECT_GROUP_FLOOR_UNION = 'floorunion';
export const MAP_OBJECT_GROUP_FLOOR_UNION_AREA = 'floorunionarea';
export const MAP_OBJECT_GROUP_KILLZONE = 'killzone';
export const MAP_OBJECT_GROUP_KILLZONE_PATH = 'killzonepath';
export const MAP_OBJECT_GROUP_MAPICON = 'mapicon';
export const MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK = 'awakenedobeliskgatewaymapicon';
export const MAP_OBJECT_GROUP_MOUNTABLE_AREA = 'mountablearea';
export const MAP_OBJECT_GROUP_PATH = 'path';
export const MAP_OBJECT_GROUP_ARROW = 'arrow';
export const MAP_OBJECT_GROUP_POLYGON = 'polygon';
export const MAP_OBJECT_GROUP_MAP_TEXT = 'maptext';
export const MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER = 'dungeonfloorswitchmarker';
export const MAP_OBJECT_GROUP_DUNGEON_START = 'dungeonstart';
export const MAP_OBJECT_GROUP_DUNGEON_TRANSPORT = 'dungeontransport';
export const MAP_OBJECT_GROUP_WALK_GRAPH = 'walkgraph';

export const WALK_GRAPH_LAYER_STYLE_SEGMENTS = 'segments';
export const WALK_GRAPH_LAYER_STYLE_AREA = 'area';

export const MAP_OBJECT_GROUP_PLAYER_POSITION = 'playerposition';

export const MAP_OBJECT_GROUP_NAMES = [
    MAP_OBJECT_GROUP_USER_MOUSE_POSITION,
    MAP_OBJECT_GROUP_PLAYER_POSITION,
    MAP_OBJECT_GROUP_ENEMY_PATROL,
    // Depends on MAP_OBJECT_GROUP_ENEMY_PATROL
    MAP_OBJECT_GROUP_ENEMY,
    // Depends on MAP_OBJECT_GROUP_ENEMY
    MAP_OBJECT_GROUP_ENEMY_PACK,
    // Depends on MAP_OBJECT_GROUP_ENEMY - totals up the enemy forces of its members
    MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT,
    MAP_OBJECT_GROUP_PATH,
    MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER,
    MAP_OBJECT_GROUP_DUNGEON_START,
    MAP_OBJECT_GROUP_DUNGEON_TRANSPORT,
    MAP_OBJECT_GROUP_BRUSHLINE,
    MAP_OBJECT_GROUP_ARROW,
    MAP_OBJECT_GROUP_POLYGON,
    MAP_OBJECT_GROUP_MAPICON,
    MAP_OBJECT_GROUP_MAP_TEXT,
    // MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK is missing on purpose; it's an alias for MAPICON
    // Depends on MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER
    MAP_OBJECT_GROUP_KILLZONE,
    MAP_OBJECT_GROUP_KILLZONE_PATH,
    MAP_OBJECT_GROUP_MOUNTABLE_AREA,
    MAP_OBJECT_GROUP_FLOOR_UNION,
    MAP_OBJECT_GROUP_FLOOR_UNION_AREA,
    MAP_OBJECT_GROUP_WALK_GRAPH
];

/**
 * The groups whose contents belong to a single dungeon route: every one of them has to be reset and
 * reloaded when the route shown on a map is swapped.
 */
export const MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE = [
    MAP_OBJECT_GROUP_PATH,
    MAP_OBJECT_GROUP_BRUSHLINE,
    MAP_OBJECT_GROUP_ARROW,
    MAP_OBJECT_GROUP_POLYGON,
    MAP_OBJECT_GROUP_MAPICON,
    MAP_OBJECT_GROUP_MAP_TEXT,
    MAP_OBJECT_GROUP_KILLZONE,
    MAP_OBJECT_GROUP_KILLZONE_PATH,
];

// Map
export const MAP_FACADE_STYLE_SPLIT_FLOORS = 'split_floors';
export const MAP_FACADE_STYLE_FACADE = 'facade';
export const MAP_FACADE_STYLE_BOTH = 'both';

export const MAP_MAX_LAT = -256;
export const MAP_MAX_LNG = 384;
// Must match CoordinatesService::MAP_SIZE / ::MAP_ASPECT_RATIO
export const MAP_SIZE = 256;
export const MAP_ASPECT_RATIO = 1.5;

// Enemy display types - kept in lockstep with Enemy::DISPLAY_TYPE_ALL, which sanitizes the
// enemy_display_type cookie before it reaches the map (EnemyDisplayTypeTest guards the parity)
export const DISPLAY_TYPE_ENEMY_PORTRAIT = 'enemy_portrait';
export const DISPLAY_TYPE_NPC_CLASS = 'npc_class';
export const DISPLAY_TYPE_NPC_TYPE = 'npc_type';
export const DISPLAY_TYPE_ENEMY_FORCES = 'enemy_forces';
export const DISPLAY_TYPE_ENEMY_GROUP = 'enemy_group';
export const DISPLAY_TYPE_ENEMY_SKIPPABLE = 'enemy_skippable';
export const DISPLAY_TYPE_ENEMY_WORTH = 'enemy_worth';
export const DISPLAY_TYPE_DEFAULT = DISPLAY_TYPE_ENEMY_PORTRAIT;
export const DISPLAY_TYPE_ALL = [
    DISPLAY_TYPE_ENEMY_PORTRAIT,
    DISPLAY_TYPE_NPC_CLASS,
    DISPLAY_TYPE_NPC_TYPE,
    DISPLAY_TYPE_ENEMY_FORCES,
    DISPLAY_TYPE_ENEMY_GROUP,
    DISPLAY_TYPE_ENEMY_SKIPPABLE,
    DISPLAY_TYPE_ENEMY_WORTH,
];

// Map context
export const MAP_CONTEXT_TYPE_DUNGEON_ROUTE = 'dungeonroute';
export const MAP_CONTEXT_TYPE_LIVE_SESSION = 'livesession';
export const MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT = 'mappingVersionEdit';
export const MAP_CONTEXT_TYPE_DUNGEON_EXPLORE = 'dungeonExplore';
export const MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH = 'dungeonRouteSearch';
export const MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE = 'dungeonRouteCompare';

// Dungeons
export const DUNGEON_SIEGE_OF_BORALUS = 'siegeofboralus';
export const DUNGEON_THE_NEXUS = 'thenexus';
export const DUNGEON_ALGETHAR_ACADEMY = 'dragonacademy'; // Dragonflight version!!

// Kill zones
export const NUMBER_STYLE_PERCENTAGE = 'percentage';
export const NUMBER_STYLE_ENEMY_FORCES = 'enemy_forces';

// Affixes
export const AFFIX_BOLSTERING = 'Bolstering';
export const AFFIX_BURSTING = 'Bursting';
export const AFFIX_EXPLOSIVE = 'Explosive';
export const AFFIX_FORTIFIED = 'Fortified';
export const AFFIX_GRIEVOUS = 'Grievous';
export const AFFIX_INFESTED = 'Infested';
export const AFFIX_NECROTIC = 'Necrotic';
export const AFFIX_QUAKING = 'Quaking';
export const AFFIX_RAGING = 'Raging';
export const AFFIX_RELENTLESS = 'Relentless';
export const AFFIX_SANGUINE = 'Sanguine';
export const AFFIX_SKITTISH = 'Skittish';
export const AFFIX_TEEMING = 'Teeming';
export const AFFIX_TYRANNICAL = 'Tyrannical';
export const AFFIX_VOLCANIC = 'Volcanic';
export const AFFIX_REAPING = 'Reaping';
export const AFFIX_BEGUILING = 'Beguiling';
export const AFFIX_AWAKENED = 'Awakened';
export const AFFIX_INSPIRING = 'Inspiring';
export const AFFIX_SPITEFUL = 'Spiteful';
export const AFFIX_STORMING = 'Storming';
export const AFFIX_PRIDEFUL = 'Prideful';
export const AFFIX_TORMENTED = 'Tormented';
export const AFFIX_UNKNOWN = 'Unknown';
export const AFFIX_INFERNAL = 'Infernal';
export const AFFIX_ENCRYPTED = 'Encrypted';
export const AFFIX_SHROUDED = 'Shrouded';
export const AFFIX_THUNDERING = 'Thundering';
export const AFFIX_AFFLICTED = 'Afflicted';
export const AFFIX_ENTANGLING = 'Entangling';
export const AFFIX_INCORPOREAL = 'Incorporeal';
export const AFFIX_XALATATHS_BARGAIN_ASCENDANT = 'Xal\'atath\'s Bargain: Ascendant';
export const AFFIX_XALATATHS_BARGAIN_DEVOUR = 'Xal\'atath\'s Bargain: Devour';
export const AFFIX_XALATATHS_BARGAIN_VOIDBOUND = 'Xal\'atath\'s Bargain: Voidbound';
export const AFFIX_XALATATHS_BARGAIN_OBLIVION = 'Xal\'atath\'s Bargain: Oblivion';
export const AFFIX_XALATATHS_BARGAIN_FRENZIED = 'Xal\'atath\'s Bargain: Frenzied';
export const AFFIX_XALATATHS_GUILE = 'Xal\'atath\'s Guile';
export const AFFIX_CHALLENGERS_PERIL = 'Challenger\'s Peril';

// Dungeon Speedrun Required Npcs - mirrors App\Models\DungeonDifficulty
export const DUNGEON_DIFFICULTY_10_MAN = 1;
export const DUNGEON_DIFFICULTY_25_MAN = 2;
export const DUNGEON_DIFFICULTY_20_MAN = 3;
export const DUNGEON_DIFFICULTY_40_MAN = 4;
export const DUNGEON_DIFFICULTIES = [
    DUNGEON_DIFFICULTY_10_MAN,
    DUNGEON_DIFFICULTY_25_MAN,
    DUNGEON_DIFFICULTY_20_MAN,
    DUNGEON_DIFFICULTY_40_MAN,
];

// NPC Classifications
export const NPC_CLASSIFICATION_ID_NORMAL = 1;
export const NPC_CLASSIFICATION_ID_ELITE = 2;
export const NPC_CLASSIFICATION_ID_BOSS = 3;
export const NPC_CLASSIFICATION_ID_FINAL_BOSS = 4;
export const NPC_CLASSIFICATION_ID_RARE = 5;

// NPC Types
export const NPC_TYPE_ABERRATION = 1;
export const NPC_TYPE_BEAST = 2;
export const NPC_TYPE_CRITTER = 3;
export const NPC_TYPE_DEMON = 4;
export const NPC_TYPE_DRAGONKIN = 5;
export const NPC_TYPE_ELEMENTAL = 6;
export const NPC_TYPE_GIANT = 7;
export const NPC_TYPE_HUMANOID = 8;
export const NPC_TYPE_MECHANICAL = 9;
export const NPC_TYPE_UNDEAD = 10;
export const NPC_TYPE_UNCATEGORIZED = 11;

// Hard coded NPC IDs we need to add exceptions for
export const NPC_ID_NATHREZIM_INFILTRATOR = 189878;
export const NPC_ID_ZUL_GAMUX = 190128;

// Seasonal types
export const ENEMY_SEASONAL_TYPE_BEGUILING = 'beguiling';
export const ENEMY_SEASONAL_TYPE_AWAKENED = 'awakened';
export const ENEMY_SEASONAL_TYPE_INSPIRING = 'inspiring';
export const ENEMY_SEASONAL_TYPE_TORMENTED = 'tormented';
export const ENEMY_SEASONAL_TYPE_ENCRYPTED = 'encrypted';
export const ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER = 'mdt_placeholder';
export const ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION = 'requires_activation';
export const ENEMY_SEASONAL_TYPE_SHROUDED = 'shrouded';
export const ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX = 'shrouded_zul_gamux';
export const ENEMY_SEASONAL_TYPE_NO_SHROUDED = 'no_shrouded';

// Expansions
export const EXPANSION_CLASSIC = 'classic';
export const EXPANSION_TBC = 'tbc';
export const EXPANSION_WOTLK = 'wotlk';
export const EXPANSION_CATACLYSM = 'cata';
export const EXPANSION_MOP = 'mop';
export const EXPANSION_WOD = 'wod';
export const EXPANSION_LEGION = 'legion';
export const EXPANSION_BFA = 'bfa';
export const EXPANSION_SHADOWLANDS = 'sl';
export const EXPANSION_DRAGONFLIGHT = 'df';
export const EXPANSION_TWW = 'tww';
export const EXPANSION_MIDNIGHT = 'midnight';
export const EXPANSION_THE_LAST_TITAN = 'tlt';

// Map icons
export const MAP_ICON_TYPE_SPELL_BLOODLUST = 'spell_bloodlust';
export const MAP_ICON_TYPE_SPELL_HEROISM = 'spell_heroism';
export const MAP_ICON_TYPE_DOT_YELLOW = 'dot_yellow';

// Metrics
export const METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY = 1;

export const METRIC_TAG_MDT_COPY_VIEW = 'view';
export const METRIC_TAG_MDT_COPY_EMBED = 'embed';

// Teeming states
export const TEEMING_VISIBLE = 'visible';
export const TEEMING_HIDDEN = 'hidden';

// Published states - must match App\Models\PublishedState
export const PUBLISHED_STATE_UNPUBLISHED = 'unpublished';
export const PUBLISHED_STATE_TEAM = 'team';
export const PUBLISHED_STATE_WORLD_WITH_LINK = 'world_with_link';
export const PUBLISHED_STATE_WORLD = 'world';

// Game versions
export const GAME_VERSION_RETAIL = 'retail';
export const GAME_VERSION_CLASSIC_ERA = 'classic';
export const GAME_VERSION_WOTLK = 'wotlk';
export const GAME_VERSION_BETA = 'beta';
export const GAME_VERSION_CATA = 'cata';
export const GAME_VERSION_MOP = 'mop';
export const GAME_VERSION_TBC = 'tbc';
export const GAME_VERSION_SOD = 'sod';

// Wowhead's page locale path per app locale - must match App\Service\WagoTools\GameLocale::wowheadPath()
export const WOWHEAD_LOCALE_PATHS = {
    de_DE: 'de',
    es_ES: 'es',
    es_MX: 'mx',
    fr_FR: 'fr',
    it_IT: 'it',
    ko_KR: 'ko',
    pt_BR: 'pt',
    ru_RU: 'ru',
    zh_CN: 'cn',
    zh_TW: 'tw',
};

// Mountable Areas
export const MOVEMENT_SPEED_DEFAULT = 7;
export const MOVEMENT_SPEED_MOUNTED = 14;

// Combat log
export const COMBAT_LOG_EVENT_EVENT_TYPE_NPC_DEATH = 'npc_death';
export const COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_DEATH = 'player_death';
export const COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_SPELL = 'player_spell';

export const COMBAT_LOG_EVENT_DATA_TYPE_PLAYER_POSITION = 'player_position';
export const COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_POSITION = 'enemy_position';
export const COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_FAILURE = 'enemy_failure';

/** How the heatmap renderer folds together points that share a screen space bucket - see HeatPlugin::setCombineMode */
export const HEAT_COMBINE_MODE_SUM = 'sum';
export const HEAT_COMBINE_MODE_MAX = 'max';

// User roles
export const USER_ROLE_ADMIN = 'admin';
export const USER_ROLE_INTERNAL_TEAM = 'internal_team';
export const USER_ROLE_USER = 'user';

// Leaflet constants
export const LEAFLET_PANE_MAP = 'mapPane';
export const LEAFLET_PANE_TILE = 'tilePane';
export const LEAFLET_PANE_OVERLAY = 'overlayPane';
export const LEAFLET_PANE_SHADOW = 'shadowPane';
export const LEAFLET_PANE_MARKER = 'markerPane';
export const LEAFLET_PANE_TOOLTIP = 'tooltipPane';
export const LEAFLET_PANE_POPUP = 'popupPane';
// Created when the first border around a chained pull is drawn
export const CHAINED_PULL_PANE = 'chainedPullPane';
export const ENEMY_CANVAS_PANE = 'enemyCanvasPane';
export const POLYGON_PANE = 'polygonPane';
export const MAP_TEXT_PANE = 'mapTextPane';

/**
 * Returns a function which returns the polyline_default_color cookie value or a random color if none was set.
 */
export function polylineDefaultColor(): string {
    let defaultColor = Cookies.get('polyline_default_color');
    if (defaultColor === undefined || defaultColor === null || defaultColor === 'null') {
        // Return the random color function
        return randomColor();
    } else {
        return withoutAlpha(defaultColor);
    }
}

/**
 * @returns The polyline_default_weight cookie value, or 3 if none was set. Browsers can hold a cookie of 0,
 * which stands for the thinnest line.
 */
export function polylineDefaultWeight(): number {
    let defaultWeight = parseInt(Cookies.get('polyline_default_weight') ?? '');

    return isNaN(defaultWeight) ? 3 : Math.min(c.map.polyline.maxWeight, Math.max(c.map.polyline.minWeight, defaultWeight));
}

/**
 * @returns The polygon_default_fill_opacity cookie value in percent, or 20 if none was set.
 */
export function polygonDefaultFillOpacity(): number {
    let defaultFillOpacity = parseInt(Cookies.get('polygon_default_fill_opacity') ?? '');

    return isNaN(defaultFillOpacity) ? 20 : defaultFillOpacity;
}

export const c = {
    patreonbenefits: {
        ad_free: 'ad-free',
        unlimited_dungeonroutes: 'unlimited-dungeonroutes',
        unlimited_routes: 'unlimited-routes',
        animated_polylines: 'animated-polylines'
    },
    gameData: {
        scalingFactor: 1.10,
        scalingFactorPast10: 1.10,
        fortifiedScalingFactor: 1.2,
        tyrannicalScalingFactor: 1.3,
        thunderingScalingFactor: 1.05,
        guileScalingFactor: 1.3,
    },
    map: {
        settings: {
            defaultMaxZoom: 5,
            zoomStep: 0.5,
            // Used when adjusting the map zoom level
            wheelPxPerZoomLevelMin: 60, // faster
            wheelPxPerZoomLevelMax: 600, // slower
            tileWidth: 384,
            tileHeight: 256
        },
        leafletSettings: {
            // Context menu when right clicking stuff
            contextmenu: true,
            zoomControl: false,
            minZoom: 1,
            maxZoom: 10,
            maxNativeZoom: 5,
            zoomSnap: 0,
            boxZoom: false,
            wheelDebounceTime: 100,
            // Controlled through the map zoom speed now
            // wheelPxPerZoomLevel: 400
        },
        heatmapSettings: {
            minOpacity: 0.1,
            radius: 30
        },
        admin: {
            mapobject: {
                colors: {
                    mouseoverAddEnemy: '#5DE27F',
                    mouseoverAddEnemyBorder: '#347D47',
                }
            }
        },
        mapicon: {
            calculateSize: function (value: number) {
                return Math.floor(value * Math.max(1, (getState().getMapZoomLevel() / 2.5)));
            }
        },
        enemy: {
            /**
             * At whatever zoom various modifiers are displayed on the map
             */
            truesight_display_zoom: 3,
            teeming_display_zoom: 3,
            colors: [
                /*'#C000F0',
                '#E25D5D',
                '#5DE27F'*/
                'green', 'yellow', 'orange', 'red', 'purple'
            ],
            mdt_size_factor: 0.5,
            boss_size_factor: 1.2,
            minSize: function () {
                let result = getState().getMapContext().getMinEnemySizeDefault();

                let currentFloor = getState().getCurrentFloor() as Floor;

                if (currentFloor.min_enemy_size !== null) {
                    result = currentFloor.min_enemy_size!;
                }

                return result;
            },
            maxSize: function () {
                let result = getState().getMapContext().getMaxEnemySizeDefault();

                let currentFloor = getState().getCurrentFloor() as Floor;

                if (currentFloor.max_enemy_size !== null) {
                    result = currentFloor.max_enemy_size!;
                }

                return result;
            },
            margin: 2,
            calculateMargin: function (size: number) {
                let range = c.map.enemy.maxSize() - c.map.enemy.minSize();
                let zeroBased = (size - c.map.enemy.minSize());
                return (zeroBased / range) * c.map.enemy.margin;
            },
            calculateSize: function (health: number, minHealth: number, maxHealth: number) {
                // Perhaps some enemies are below minHealth, should not be lower than it, nor higher than max health (bosses)
                health = Math.min(Math.max(health, minHealth), maxHealth);

                // Offset the min health
                health -= minHealth;
                maxHealth -= minHealth;

                // Scale factor
                let scale = Math.max(1, getState().getMapZoomLevel() / 2.0);

                let result = (c.map.enemy.minSize() + ((health / maxHealth) * (c.map.enemy.maxSize() - c.map.enemy.minSize()))) * scale;

                // Return the correct size
                return Math.ceil(result);
            },
            getKeyScalingFactor(keyLevel: number, affixes: string[] = []) {
                let keyLevelFactor = 1;
                // 2 because we start counting up at key level 3 (+2 = 0)
                for (let i = 1; i < keyLevel; i++) {
                    keyLevelFactor *= (i < 10 ? c.gameData.scalingFactor : c.gameData.scalingFactorPast10);
                }

                if (affixes.includes(AFFIX_FORTIFIED)) {
                    keyLevelFactor *= c.gameData.fortifiedScalingFactor;
                }
                if (affixes.includes(AFFIX_TYRANNICAL)) {
                    keyLevelFactor *= c.gameData.tyrannicalScalingFactor;
                }
                if (affixes.includes(AFFIX_THUNDERING)) {
                    keyLevelFactor *= c.gameData.thunderingScalingFactor;
                }
                if (keyLevel >= 12 && affixes.includes(AFFIX_XALATATHS_GUILE)) {
                    keyLevelFactor *= c.gameData.guileScalingFactor;
                }

                return Math.round(keyLevelFactor * 100) / 100;
            },
            calculateBaseHealthForKey(scaledHealth: number, keyLevel: number, affixes: string[] = []) {
                return Math.round(scaledHealth / c.map.enemy.getKeyScalingFactor(keyLevel, affixes));
            },
            calculateHealthForKey(baseHealth: number, keyLevel: number, affixes: string[] = []) {
                return Math.round(baseHealth * c.map.enemy.getKeyScalingFactor(keyLevel, affixes));
            }
        },
        adminenemy: {
            mdtPolylineOptions: {
                color: '#00FF00',
                weight: 1
            },
            mdtPolylineMismatchOptions: {
                color: '#FFA500',
                weight: 1
            },
            exclusiveEnemyOptions: {
                color: '#00ffe1',
                weight: 2
            }
        },
        adminenemypatrol: {
            polylineOptions: {
                color: '#730099',
                weight: 2,
                opacity: 1,
            },
        },
        adminenemyforcescheckpoint: {
            polylineOptions: {
                color: '#0d6efd',
                weight: 2,
                opacity: 0.6,
            },
        },
        enemypack: {
            // Function so that you could do custom stuff with it if you want
            defaultColor: function () {
                return '#5993D2';
            },
            margin: 2,
            arcSegments: function (nr: number) {
                return Math.max(5, (9 - nr) + (getState().getMapZoomLevel() * 2));
            },
            polygonOptions: {
                weight: 1,
                fillOpacity: 0.3,
                opacity: 1
            },
            polylineOptionsAnimated: {
                opacity: 1,
                delay: 400,
                dashArray: [10, 20],
                // pulseColorLight: '#FFF',
                // pulseColorDark: '#000',
                hardwareAcceleration: true,
                use: L.polyline
            },
        },
        enemypatrol: {
            // Function so that you could do custom stuff with it if you want
            defaultColor: function () {
                return '#003280';
            },
            margin: 0.6,
            arcSegments: function (nr: number) {
                return Math.max(5, (9 - nr) + (getState().getMapZoomLevel() * 2));
            },
            polygonOptions: {
                weight: 1,
                fillOpacity: 0,
                opacity: 1
            },

            defaultWeight: 2,
            polylineOptions: {
                color: '#090',
                weight: 2,
                opacity: 0,
            },

            polylineOptionsHighlighted: {
                opacity: 1,
                weight: 4,
            },

            polylineDecoratorOptions: {
                fillOpacity: 0.5,
                opacity: 0.5,
                weight: 2,
            },

            polylineDecoratorOptionsHighlighted: {
                fillOpacity: 1,
                opacity: 1,
                weight: 4,
            },
        },
        dungeonfloorswitchmarker: {
            floorUnionConnectionPolylineOptions: {
                color: '#006b77',
                opacity: 0.1,
                weight: 3,
            },
            floorUnionConnectionPolylineMouseoverOptions: {
                opacity: 1
            }
        },
        dungeontransport: {
            connectionPolylineOptions: {
                opacity: 0.8,
                weight: 3,
                dashArray: '6, 6',
            },
            connectionPolylineMouseoverOptions: {
                opacity: 1
            },
            factionColors: {
                any: '#ffd100',
                horde: '#b30000',
                alliance: '#0078ff',
            }
        },
        path: {
            defaultColor: polylineDefaultColor,
        },
        arrow: {
            defaultColor: polylineDefaultColor,
        },
        polygon: {
            defaultFillOpacity: polygonDefaultFillOpacity,
            fillOpacityStep: 10,
            // Must match Polygon::VERTICES_MAX
            maxVertices: 100,
            drawError: {
                color: '#e1e100',
                timeout: 2500,
            },
        },
        mapText: {
            // Must match MapText::FONT_SIZES
            fontSizes: [6, 7, 8, 9, 10, 11, 12, 14, 16, 18, 20, 24, 28, 32, 40, 48],
            defaultFontSize: 12,
            defaultColor: '#ffffff',
            // Must match MapText::TEXT_MAX_LENGTH
            maxLength: 2000,
            // The colours Mythic Dungeon Tools offers for a part of a text, next to those of the classes
            basicColors: [
                {key: 'white', color: '#ffffff'},
                {key: 'gray', color: '#9d9d9d'},
                {key: 'yellow', color: '#ffd100'},
                {key: 'orange', color: '#ff8000'},
                {key: 'red', color: '#ff3030'},
                {key: 'green', color: '#1eff00'},
                {key: 'blue', color: '#0070dd'},
                {key: 'purple', color: '#a335ee'},
            ],
            // A font size is in the pixels of Mythic Dungeon Tools' map, which has this many to a map unit
            pixelsPerMapUnit: 2.185,
            // The height of the page's header, and what the popup grows by once its selects and its text editor are in place
            popupPanPadding: [5, 185] as L.PointTuple,
        },
        polyline: {
            defaultColor: polylineDefaultColor,
            defaultColorAnimated: '#F00',
            defaultWeight: polylineDefaultWeight,
            // Must match Polyline::WEIGHT_MIN and Polyline::WEIGHT_MAX
            minWeight: 1,
            maxWeight: 5,
            polylineOptionsAnimated: {
                opacity: 1,
                delay: 400,
                dashArray: [10, 20],
                // pulseColorLight: '#FFF',
                // pulseColorDark: '#000',
                hardwareAcceleration: true,
                use: L.polyline
            },
            awakenedObeliskGatewayPolylineColor: '#80FF1A',
            awakenedObeliskGatewayPolylineColorAnimated: '#244812',
            awakenedObeliskGatewayPolylineWeight: 3,
            killzonepath: {
                color: '#F00',
                colorAnimated: '#F00',
                weight: 5,
                transportDashArray: '10, 10',
            },
        },
        brushline: {
            /**
             * The minimum distance (squared) that a point must have before it's added to the line from the previous
             * point. This is to prevent points from being too close to eachother and reducing performance, increasing
             * bandwidth and storage in database (though that's not that big of a deal).
             **/
            minDrawDistanceSquared: 3
        },
        killzone: {
            // Function so that you could do custom stuff with it if you want
            defaultColor: function () {
                return '#5993D2';
            },
            percentage_display_zoom_default: 3,
            getCurrentFloorPercentageDisplayZoom: function () {
                return (getState().getCurrentFloor() as Floor).percentage_display_zoom ?? c.map.killzone.percentage_display_zoom_default;
            },
            colors: {
                unsavedBorder: '#E25D5D',

                editedBorder: '#E2915D',

                savedBorder: '#5DE27F',

                mouseoverAddObject: '#5993D2',
            },
            polylineOptions: {
                color: Cookies.get('polyline_default_color'),
                weight: 1
            },
            polygonOptions: {
                color: function (previousPullColor: string | null = null) {
                    let isPreviousColorDark = typeof previousPullColor === 'undefined' || previousPullColor === null ? false : isColorDark(previousPullColor);
                    let color = null;

                    // Generate colors until a valid color pops up
                    do {
                        color = randomColor();
                    } while (isColorDark(color) === isPreviousColorDark || ['orange', 'brown', 'vermilion'].includes(hex2name(color)));

                    return color;
                }, //Cookies.get('polyline_default_color'),
                weight: 2,
                fillOpacity: 0.3,
                opacity: 1,
            },
            // Whenever the killzone is selected or focused by the user to adjust it
            polygonOptionsSelected: {
                delay: 400,
                dashArray: [10, 20],
                pulseColorLight: '#FFF',
                pulseColorDark: '#000',
                hardwareAcceleration: true,
                use: L.polygon
            },
            margin: 2,
            arcSegments: function (nr: number) {
                return Math.max(5, (9 - nr) + (getState().getMapZoomLevel() * 2));
            },
            // Whenever the user clicks on a killzone, the map will pan to the killzone using these settings
            // https://leafletjs.com/reference.html#zoom/pan-options
            selectionSetViewOptions: {
                animate: true,
                duration: 1
            }
        },
        chainedPull: {
            // Pixels that the border sticks out on each side of the line it goes around
            borderWidth: 3,
        },
        killZonePath: {
            defaultHandlers: [[0, '#ff0000'], [50, '#0000BB'], [100, '#00ff00']] as [number, string][],
        },
        routeOverlay: {
            // One per slot. Kept clear of Keystone Green (#00bc8c), Raider Gold (#ffbd0a) and the danger red. In
            // CIELAB the closest two are 45 apart, 34 under simulated deuteranopia and 23 under protanopia; the dash
            // pattern tells them apart where the colour does not. The pane's dark halo keeps them legible on the
            // light parchment floors as well as on dark ones.
            slots: [
                {color: '#56B4E9', dashArray: null, chipAngle: -90},
                {color: '#F0E442', dashArray: '10 6', chipAngle: -18},
                {color: '#F0509E', dashArray: '1 6', chipAngle: 54},
                {color: '#F5F5F5', dashArray: '12 5 2 5', chipAngle: 126},
                {color: '#A05CFF', dashArray: '18 6', chipAngle: 198},
            ],
            // Each slot draws its lines and outlines in the Leaflet pane `${pane}${slot}`, above the map's own pulls
            // and paths, and its pull chips and map icons in `${labelPane}${slot}`, above the enemies
            pane: 'routeoverlay',
            labelPane: 'routeoverlaylabel',
            // The arcs of the routes that are not emphasised, while one is
            dimmedRingOpacity: 0.25,
            // The ring of an enemy every visible route pulls, while the differences are shown. Apart from every slot
            // colour, the white of slot 3 included.
            neutralRingColor: '#A0A5AD',
            outlineWeight: 3,
            // In map units, like c.map.killzone.margin: the outline of slot n lies margin + n * marginStep out, all
            // of them outside the outline of the enemy pack (c.map.enemypack.margin)
            margin: 3,
            marginStep: 0.75,
            // Pixels from the centre of the pull to its number chip
            chipDistance: 16,
            pathWeight: 3,
            // Pixels between the paths of neighbouring slots, so routes sharing a corridor draw side by side
            pathOffsetStep: 4,
            pathOpacity: 0.9,
            // Pixels; the ring around an enemy pulled by visible overlays
            ringWidth: 3,
        },
        walkgraph: {
            color: '#00e5ff',
            // Each band is drawn as one polyline; the bands shade from rarely to often walked
            bands: [
                {weight: 1.5, opacity: 0.25},
                {weight: 2, opacity: 0.4},
                {weight: 2.5, opacity: 0.55},
                {weight: 3, opacity: 0.75},
                {weight: 3.5, opacity: 0.95},
            ],
            area: {
                weight: 2,
                opacity: 0.9,
                fillOpacity: 0.2,
            },
        },
        mountablearea: {
            color: '#eb4934',
            margin: 2,
            arcSegments: function (nr: number) {
                return Math.max(5, (9 - nr) + (getState().getMapZoomLevel() * 2));
            },
            polygonOptions: {
                color: '#eb4934',
                weight: 1,
                fillOpacity: 0.3,
                opacity: 1
            },
        },
        floorunion: {
            polygonOptions: {
                color: '#ff6200',
                weight: 1,
                fillOpacity: 0.3,
                opacity: 1
            },
        },
        floorunionarea: {
            color: '#00b08c',
        },
        enemymultiselect: {
            // Matches the border of a selected enemy
            color: 'yellow',
        },
        facadefloornavigation: {
            polygonOptions: {
                color: '#ffffff',
                weight: 2,
                opacity: 0.9,
                fillColor: '#ffffff',
                fillOpacity: 0.15,
                interactive: false,
            },
            tooltipOptions: {
                permanent: true,
                direction: 'center',
                className: 'facade_floor_navigation_tooltip',
            },
        },
        placeholderColors: {},
        editsidebar: {
            pullGradient: {
                defaultHandlers: [[0, '#FF0000'], [100, '#00FF00']] as [number, string][]
            },
            pullsWorkbench: {
                description: {
                    maxLength: 500,
                    warningThreshold: 0.75
                }
            }
        },
        colorPickerDefaultOptions: {
            theme: 'nano', // 'classic' or 'monolith', or 'nano',

            // Set in state manager when class colors are set
            swatches: [] as string[],

            // Pulls and lines are stored as #rrggbb, the server refuses a translucent color
            lockOpacity: true,

            components: {

                // Main components
                preview: true,
                opacity: false,
                hue: true,

                // Input / output Options
                interaction: {
                    hex: true,
                    rgba: true,
                    hsla: false,
                    hsva: false,
                    cmyk: false,
                    input: true,
                    clear: false,
                    save: true
                }
            }
        },
        echo: {
            tooltipFadeOutTimeoutMs: 3000,
            // Saving many pulls at once sends the others a message per pull, some 50 ms apart. What needs doing only once
            // for all of them waits until this long after the last one, in milliseconds
            burstWaitMs: 300,
            // The longest it waits while messages keep coming, in milliseconds
            burstMaxWaitMs: 3000,
            // The amount of time that must pass before another mouse location is saved to be synced to others, in milliseconds
            mousePollFrequencyMs: 100,
            // How often to send the mouse frequency, in milliseconds
            mouseSendFrequencyMs: 500,
            // The maximum time a received player position is allowed to glide to its new location, in milliseconds
            playerPositionSmoothingMaxMs: 10000,
            // The amount of users before an overflow is initiated
            userOverflowCount: 1
        },
        sanitizeTextDefaultAllowedTags: ['a', 'h4', 'h5', 'h6', 'b', 'i', 'br'],
        sanitizeText: function (text: any, convertLineEnding: boolean = true) {
            if (text === null || typeof text !== 'string') {
                return text;
            }

            let allowedTags = c.map.sanitizeTextDefaultAllowedTags;

            if (convertLineEnding === true) {
                text = text.replaceAll('\n', '<br>');

                if (!allowedTags.includes('br')) {
                    allowedTags.push('br');
                }
            }

            return filterHTML(text, allowedTags, getState().getSanitizeAllowedDomains());
        }
    }
};
