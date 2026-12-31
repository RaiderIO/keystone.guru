import {c, cookieDefaultAttributes, DISPLAY_TYPE_ALL, DISPLAY_TYPE_DEFAULT, MAP_CONTEXT_TYPE_DUNGEON_EXPLORE, MAP_CONTEXT_TYPE_DUNGEON_ROUTE, MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE, MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH, MAP_CONTEXT_TYPE_LIVE_SESSION, MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT, MAP_FACADE_STYLE_FACADE, MAP_FACADE_STYLE_SPLIT_FLOORS, NUMBER_STYLE_ENEMY_FORCES, NUMBER_STYLE_PERCENTAGE} from './constants.ts';
import {withoutAlpha} from './colorutil.ts';
import {MapContextDungeonExplore} from './mapcontext/mapcontextdungeonexplore.ts';
import {MapContextDungeonRoute} from './mapcontext/mapcontextdungeonroute.ts';
import {MapContextDungeonRouteCompare} from './mapcontext/mapcontextdungeonroutecompare.ts';
import {MapContextDungeonRouteSearch} from './mapcontext/mapcontextdungeonroutesearch.ts';
import {MapContextLiveSession} from './mapcontext/mapcontextlivesession.ts';
import {MapContextMappingVersionEdit} from './mapcontext/mapcontextmappingversionedit.ts';
import {Signalable} from './signalable.ts';
import type {Floor} from '../types/mapping.d.ts';
import {ajaxRequest} from './ajaxrequest.ts';
import type {MapContextDungeonExploreOptions} from './mapcontext/mapcontextdungeonexplore.ts';
import type {MapContextDungeonRouteOptions} from './mapcontext/mapcontextdungeonroute.ts';
import type {MapContextDungeonRouteCompareOptions} from './mapcontext/mapcontextdungeonroutecompare.ts';
import type {MapContextDungeonRouteSearchOptions} from './mapcontext/mapcontextdungeonroutesearch.ts';
import type {MapContextLiveSessionOptions} from './mapcontext/mapcontextlivesession.ts';
import type {MapContextMappingVersionEditOptions} from './mapcontext/mapcontextmappingversionedit.ts';

export class StateManager extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        MDTMAPPINGMODEENABLED_CHANGED: 'mdtmappingmodeenabled:changed',
        ECHO_ENABLED: 'echo:enabled',
        ENEMYDISPLAYTYPE_CHANGED: 'enemydisplaytype:changed',
        HEATMAPSHOWTOOLTIPS_CHANGED: 'heatmapshowtooltips:changed',
        HEATMAPSHOWONTOP_CHANGED: 'heatmapshowontop:changed',
        UNKILLEDENEMYOPACITY_CHANGED: 'unkilledenemyopacity:changed',
        UNKILLEDIMPORTANTENEMYOPACITY_CHANGED: 'unkilledimportantenemyopacity:changed',
        ENEMYAGGRESSIVENESSBORDER_CHANGED: 'enemyaggressivenessborder:changed',
        ENEMYDANGEROUSBORDER_CHANGED: 'enemydangerousborder:changed',
        FLOORID_PAGELOADREQUIRED: 'floorid:pageloadrequired',
        FLOORID_CHANGED: 'floorid:changed',
        MAPZOOMSPEED_CHANGED: 'mapzoomspeed:changed',
        MAPZOOMLEVEL_CHANGED: 'mapzoomlevel:changed',
        MAPFACADESTYLE_CHANGED: 'mapfacadestyle:changed',
        MAPNUMBERSTYLE_CHANGED: 'mapnumberstyle:changed',
        KILLZONESNUMBERSTYLE_CHANGED: 'killzonesnumberstyle:changed',
        KILLZONEPATHWEIGHT_CHANGED: 'killzonepathweight:changed',
        KILLZONEPATHWALKED_CHANGED: 'killzonepathwalked:changed',
        PULLSSIDEBARFLOORSWITCHVISIBILITY_CHANGED: 'pullssidebarfloorswitchvisibility:changed',
        DUNGEONSPEEDRUNREQUIREDNPCSSHOWALL_CHANGED: 'dungeonspeedrunrequirednpcsshowall:changed',
        ECHOCURSORSENABLED_CHANGED: 'echocursorsenabled:changed',
        SNACKBAR_ADD: 'snackbar:add',
        SNACKBAR_REMOVE: 'snackbar:remove',
    });

    declare _debug: boolean;
    declare _mapContext: any;
    declare laravelEchoEnabled: boolean;
    declare laravelEchoAppKey: string;
    declare _echoHandler: EchoHandler | null;
    declare _map: DungeonMap | null;
    declare _enemyDisplayType: string | null;
    declare _floorId: number | string | null;
    declare _mapZoomLevel: number;
    declare _userData: any;
    declare _mdtMappingModeEnabled: boolean;
    declare _forcedMapFacadeStyle: string | null;
    declare _visibleFloorsByFloorId: Map<number, Floor> | null;
    declare mapIconTypes: any[];
    declare classColors: any[];
    declare patreonBenefits: string[];
    declare killZones: object[];
    declare snackbarIds: string[];
    declare snackbarsAdded: number;
    declare _sanitizeAllowedDomains: string[];
    declare _cookieCache: Record<string, string | undefined>;

    constructor() {
        super();

        this._debug = false;

        // Any dungeon route we may be editing at this time
        this._mapContext = null;

        // Echohandler handler
        this.laravelEchoEnabled = false;
        this._echoHandler = null;

        /** The DungeonMap instance */
        this._map = null;
        // What enemy visual type we're displaying
        this._enemyDisplayType = null;
        // The currently displayed floor ID
        this._floorId = null;
        // Map zoom level (default = 2)
        this._mapZoomLevel = 2;
        // Details about the currently logged in user
        this._userData = null;
        // Whether we're currently in MDT select mode or not
        this._mdtMappingModeEnabled = false;
        /** A map facade style this page uses without storing it as the viewer's */
        this._forcedMapFacadeStyle = null;
        this._visibleFloorsByFloorId = null;

        // List of static arrays
        this.mapIconTypes = [];
        this.classColors = [];
        this.patreonBenefits = [];

        this.snackbarIds = [];
        this.snackbarsAdded = 0;

        this._sanitizeAllowedDomains = [];

        this._cookieCache = {};
    }

    /**
     * @private
     */
    _getCachedCookie(name: string): string | undefined {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        if (!this._cookieCache.hasOwnProperty(name)) {
            this._cookieCache[name] = Cookies.get(name);
        }

        return this._cookieCache[name];
    }

    /**
     * Drops the cached cookie values so that the next read picks up whatever was written.
     */
    invalidateCookieCache() {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this._cookieCache = {};
    }

    /**
     * Enables the Laravel Echohandler for this session.
     */
    enableLaravelEcho(appKey: string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this.laravelEchoEnabled = true;
        this.laravelEchoAppKey = appKey;
    }

    /**
     * Checks if Echo is enabled for the current session.
     */
    isEchoEnabled(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this.laravelEchoEnabled;
    }

    getLaravelEchoAppKey(): string {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this.laravelEchoAppKey;
    }

    /**
     * Gets the EchoHandler instance used for Echo communication.
     */
    getEchoHandler(): EchoHandler {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._echoHandler!;
    }

    /**
     * Get the context of the map we are editing at this point.
     */
    getMapContext(): MapContextMappingVersionEdit | MapContextDungeonRoute | MapContextLiveSession | MapContextDungeonExplore | MapContextDungeonRouteSearch {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._mapContext;
    }

    /**
     * Sets the mapContext, may either be options for a dungeonroute or options for a dungeon (admin pages)
     */
    setMapContext(mapContext: Record<string, any>) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        console.assert(mapContext instanceof Object, 'mapContext is not an Object', mapContext);

        if (mapContext.type === MAP_CONTEXT_TYPE_DUNGEON_ROUTE) {
            this._mapContext = new MapContextDungeonRoute(mapContext as MapContextDungeonRouteOptions);
        } else if (mapContext.type === MAP_CONTEXT_TYPE_LIVE_SESSION) {
            this._mapContext = new MapContextLiveSession(mapContext as MapContextLiveSessionOptions);
        } else if (mapContext.type === MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT) {
            this._mapContext = new MapContextMappingVersionEdit(mapContext as MapContextMappingVersionEditOptions);
        } else if (mapContext.type === MAP_CONTEXT_TYPE_DUNGEON_EXPLORE) {
            this._mapContext = new MapContextDungeonExplore(mapContext as MapContextDungeonExploreOptions);
        } else if (mapContext.type === MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH) {
            this._mapContext = new MapContextDungeonRouteSearch(mapContext as MapContextDungeonRouteSearchOptions);
        } else if (mapContext.type === MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE) {
            this._mapContext = new MapContextDungeonRouteCompare(mapContext as MapContextDungeonRouteCompareOptions);
        } else {
            console.error(`Unable to find map context type '${mapContext.type}'`);
        }
    }

    getSanitizeAllowedDomains(): string[] {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._sanitizeAllowedDomains;
    }

    setSanitizeAllowedDomains(allowedDomains: string[]) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        this._sanitizeAllowedDomains = allowedDomains;
    }

    isDebug() {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._debug;
    }

    setDebug(debug: boolean) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this._debug = debug;
    }

    /**
     * Gets if the MDT mapping mode is currently enabled or not.
     */
    getMdtMappingModeEnabled(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._mdtMappingModeEnabled;
    }

    /**
     * Sets the MDT mapping mode to be enabled or not.
     */
    setMdtMappingModeEnabled(enabled: boolean) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this._mdtMappingModeEnabled = enabled;
        this.signal(StateManager.SIGNALS.MDTMAPPINGMODEENABLED_CHANGED, {mdtmappingmodeenabled: this._mdtMappingModeEnabled});
    }

    /**
     * Checks if the patreon benefit is enabled for the user or not.
     */
    hasPatreonBenefit(patreonBenefit: string): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        let result = false;
        for (let i = 0; i < this.patreonBenefits.length; i++) {
            if (this.patreonBenefits[i] === patreonBenefit) {
                result = true;
                break;
            }
        }
        return result;
    }

    setPatreonBenefits(patreonBenefits: string[]) {
        this.patreonBenefits = patreonBenefits;
    }

    /**
     * Gets the dungeon map if it's set before.
     */
    getDungeonMap(): DungeonMap {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._map!;
    }

    /**
     * Sets the dungeon map for the state manager.
     */
    setDungeonMap(map: DungeonMap) {
        let self = this;

        // Unreg ourselves if necessary
        if (this._map !== null) {
            this._map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);
        }

        this._map = map;

        this.setEnemyDisplayType(this._map.options.defaultEnemyDisplayType);
        this.setHeatmapShowTooltips(this._map.options.defaultHeatmapShowTooltips);
        this.setHeatmapShowOnTop(this._map.options.defaultHeatmapShowOnTop);
        this.setUnkilledEnemyOpacity(this._map.options.defaultUnkilledEnemyOpacity);
        this.setUnkilledImportantEnemyOpacity(this._map.options.defaultUnkilledImportantEnemyOpacity);
        this.setEnemyAggressivenessBorder(this._map.options.defaultEnemyAggressivenessBorder);
        if (this._map.options.mapFacadeStyleForced) {
            this._forceMapFacadeStyle(this._map.options.mapFacadeStyle);
        } else {
            this.setMapFacadeStyle(this._map.options.mapFacadeStyle);
        }
        this.setFloorId(this._map.options.floorId);

        // Change defaults based on the hash if necessary
        if (window.location.hash.length > 0) {
            this._map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
                // Fill the hashVariables with key=>value pairs
                let hashVariables: Record<string, string> = {};
                let variables = window.location.hash.replace('#', '').split('&');

                for (let i = 0; i < variables.length; i++) {
                    let variable = variables[i];

                    let keyValue = variable.split('=');
                    hashVariables[keyValue[0]] = keyValue[1];
                }

                // Enemy display type
                if (hashVariables.hasOwnProperty('display')) {
                    self.setEnemyDisplayType(hashVariables.display);
                }
            });
        }

        // Set up the echo handler if we should
        if (this.isEchoEnabled()) {
            this._echoHandler = new EchoHandler(this._map);
            this._echoHandler.connect();

            this.signal(StateManager.SIGNALS.ECHO_ENABLED);
        }
    }

    /**
     * Get the default visual to display for all enemies.
     */
    getEnemyDisplayType(): string {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._enemyDisplayType!;
    }

    /**
     * Sets the visual type that is currently being displayed.
     */
    setEnemyDisplayType(enemyDisplayType: string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        // EnemyVisual renders any type it does not recognise as npc_class, and the value is written
        // straight back to the cookie - so an unknown type would silently become the stored preference
        this._enemyDisplayType = DISPLAY_TYPE_ALL.includes(enemyDisplayType) ?
            enemyDisplayType : DISPLAY_TYPE_DEFAULT;

        Cookies.set('enemy_display_type', this._enemyDisplayType, cookieDefaultAttributes);

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, {enemyDisplayType: this._enemyDisplayType});
    }

    /**
     * Sets whether the heatmap feature should show tooltips or not.
     */
    setHeatmapShowTooltips(visible: boolean | string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_heatmap_show_tooltips', visible ? 1 : 0, cookieDefaultAttributes);

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.HEATMAPSHOWTOOLTIPS_CHANGED, {visible: visible});
    }

    /**
     * Sets whether the heatmap should be rendered on top of enemies or behind them.
     */
    setHeatmapShowOnTop(onTop: boolean) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_heatmap_show_on_top', onTop ? 1 : 0, cookieDefaultAttributes);

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.HEATMAPSHOWONTOP_CHANGED, {onTop: onTop});
    }

    /**
     * Get the opacity at which unkilled enemies should be rendered at.
     */
    getUnkilledEnemyOpacity(): number {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        let opacity = Number(this._getCachedCookie('map_unkilled_enemy_opacity'));

        // Same hazard as getKillZonePathWeight(): the cookie may be missing on a cookie-less
        // headless render, and `opacity: NaN%` is simply dropped by the browser - rendering
        // unkilled enemies fully opaque. Fall back to the default map.ts first sets it to.
        return isNaN(opacity) ? 50 : opacity;
    }

    /**
     * Sets the opacity at which unkilled enemies should be rendered.
     */
    setUnkilledEnemyOpacity(unkilledEnemyOpacity: number | string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_unkilled_enemy_opacity', unkilledEnemyOpacity, cookieDefaultAttributes);
        this.invalidateCookieCache();

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.UNKILLEDENEMYOPACITY_CHANGED, {opacity: unkilledEnemyOpacity});
    }

    /**
     * Get the opacity at which unkilled important enemies should be rendered at.
     */
    getUnkilledImportantEnemyOpacity(): number {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        let opacity = Number(this._getCachedCookie('map_unkilled_important_enemy_opacity'));

        // See getUnkilledEnemyOpacity() - same missing-cookie fallback, different default.
        return isNaN(opacity) ? 80 : opacity;
    }

    /**
     * Sets the opacity at which unkilled important enemies should be rendered.
     */
    setUnkilledImportantEnemyOpacity(unkilledImportantEnemyOpacity: number | string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_unkilled_important_enemy_opacity', unkilledImportantEnemyOpacity, cookieDefaultAttributes);
        this.invalidateCookieCache();

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.UNKILLEDIMPORTANTENEMYOPACITY_CHANGED, {opacity: unkilledImportantEnemyOpacity});
    }

    /**
     * Get whether enemies should feature an aggressiveness border or not.
     */
    hasEnemyAggressivenessBorder(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return parseInt(this._getCachedCookie('map_enemy_aggressiveness_border')!) === 1;
    }

    /**
     * Sets whether enemies should feature an aggressiveness border or not.
     */
    setEnemyAggressivenessBorder(visible: boolean | number) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_enemy_aggressiveness_border', visible ? 1 : 0, cookieDefaultAttributes);
        this.invalidateCookieCache();

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.ENEMYAGGRESSIVENESSBORDER_CHANGED, {visible: visible});
    }

    /**
     * Get whether enemies should feature a dangerous border or not.
     */
    hasEnemyDangerousBorder(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return parseInt(this._getCachedCookie('map_enemy_dangerous_border')!) === 1;
    }

    /**
     * Sets whether enemies should feature a dangerous border or not.
     */
    setEnemyDangerousBorder(visible: boolean) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        Cookies.set('map_enemy_dangerous_border', visible ? 1 : 0, cookieDefaultAttributes);
        this.invalidateCookieCache();

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.ENEMYDANGEROUSBORDER_CHANGED, {visible: visible});
    }

    /**
     * Gets the data of the currently selected floor
     */
    getCurrentFloor(): boolean | {id: number} {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._getVisibleFloorsByFloorId().get(Number(this._floorId)) ?? false;
    }

    /**
     * Checks if the given floor is one of the floors visible in the current map context.
     */
    isVisibleFloorId(floorId: number | string): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._getVisibleFloorsByFloorId().has(Number(floorId));
    }

    /**
     * Sets the floor ID.
     */
    setFloorId(floorId: number, center: any[] | null = null, zoom: number | null = null) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        // Refuse a floor that isn't visible in this map context. getCurrentFloor() answers `false`
        // for an unknown floor, and every consumer reads `.id`/`.index` straight off that result -
        // which is `undefined` rather than a throw, so a bad floor id would otherwise propagate
        // silently into tile URLs and ajax payloads. Keeping the floor we're on is the safer of the
        // two bad options, and the error says why. Skipped while the map context is still unset,
        // so this cannot fire before statemanager.blade.php has installed one.
        if (this._mapContext !== null && !this.isVisibleFloorId(floorId)) {
            console.error(`Refusing to set floor id '${floorId}'; it is not visible in the current map context`);

            return;
        }

        // The mapping on this page is converted for one side of the facade only - the other side needs a page load
        if (this._isFacadeNavigationPageLoadRequired(floorId)) {
            this.signal(StateManager.SIGNALS.FLOORID_PAGELOADREQUIRED, {floorId: Number(floorId)});

            return;
        }

        this._floorId = floorId;

        // Let everyone know it's changed
        this.signal(StateManager.SIGNALS.FLOORID_CHANGED, {floorId: this._floorId, center: center, zoom: zoom});
    }

    /**
     * @private
     */
    _isFacadeNavigationPageLoadRequired(floorId: number | string): boolean {
        if (this._mapContext === null || this._map === null || !this.isFacadeNavigationEnabled()) {
            return false;
        }

        let floor = this._getVisibleFloorsByFloorId().get(Number(floorId));

        return !!floor!.facade !== this.isCurrentDungeonFacadeEnabled();
    }

    /**
     * Builds - once - a lookup of the map context's visible floors, keyed by their numeric id.
     * @private
     */
    _getVisibleFloorsByFloorId(): Map<number, Floor> {
        if (this._visibleFloorsByFloorId === null) {
            this._visibleFloorsByFloorId = new Map();

            let floors = this._mapContext.getVisibleFloors();
            for (let i = 0; i < floors.length; i++) {
                this._visibleFloorsByFloorId.set(Number(floors[i].id), floors[i]);
            }
        }

        return this._visibleFloorsByFloorId;
    }

    getMapZoomSpeed(): number {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        let zoomSpeed = parseInt(Cookies.get('map_zoom_speed'));

        // The cookie may be missing; fall back to the same default used when it's first set
        // (see map.ts/mapsettings.blade.php) rather than returning NaN.
        return isNaN(zoomSpeed) ? 50 : zoomSpeed;
    }

    setMapZoomSpeed(zoomSpeed: number) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        Cookies.set('map_zoom_speed', zoomSpeed, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.MAPZOOMSPEED_CHANGED, {zoomSpeed: zoomSpeed});
    }

    /**
     * Get the current map's zoom level.
     */
    getMapZoomLevel(): number {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        return this._mapZoomLevel;
    }

    /**
     * Sets the current map zoom level.
     */
    setMapZoomLevel(zoom: number) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        // Only when actually changed..
        if (zoom !== this._mapZoomLevel) {
            let previousZoomLevel = this._mapZoomLevel;
            this._mapZoomLevel = zoom;

            // Let everyone know it's changed
            this.signal(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, {
                mapZoomLevel: this._mapZoomLevel,
                previousMapZoomLevel: previousZoomLevel
            });
        }
    }

    /**
     * Gets the currently logged-in user's name, or null if not logged in.
     */
    getUser(): any {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._userData;
    }

    /**
     * Sets the data of the currently logged in user.
     */
    setUserData(userData: object | null) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this._userData = userData;
    }

    userHasRole(role: string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);
        if (this._userData === null) {
            return false;
        }

        let result = false;
        for (let i = 0; i < this._userData.roles.length; i++) {
            if (this._userData.roles[i].name === role) {
                result = true;
                break;
            }
        }

        return result;
    }

    getMapFacadeStyle(): string {
        return this._forcedMapFacadeStyle ?? Cookies.get('map_facade_style') ?? MAP_FACADE_STYLE_FACADE;
    }

    /**
     * Stores the viewer's map facade style; it replaces any style the page forced.
     */
    setMapFacadeStyle(mapFacadeStyle: string) {
        this._forcedMapFacadeStyle = null;
        Cookies.set('map_facade_style', mapFacadeStyle, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.MAPFACADESTYLE_CHANGED);
    }

    /**
     * Uses a style for this page only (e.g. an embed's mapFacadeStyle parameter), leaving the viewer's cookie alone.
     * @private
     */
    _forceMapFacadeStyle(mapFacadeStyle: string) {
        this._forcedMapFacadeStyle = mapFacadeStyle;

        this.signal(StateManager.SIGNALS.MAPFACADESTYLE_CHANGED);
    }

    /**
     * Checks if the current dungeon has facade enabled AND if we want to see it. False otherwise.
     */
    isCurrentDungeonFacadeEnabled(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._mapContext.getMappingVersion().facade_enabled &&
            this.getMapFacadeStyle() === MAP_FACADE_STYLE_FACADE &&
            this._map?.options.mapFacadeStyleForMappingVersion !== MAP_FACADE_STYLE_SPLIT_FLOORS;
    }

    /**
     * Checks if the viewer may click through the facade floor to the floors behind it. Those floors then show their
     * own mapping, so the facade style only applies while the facade floor itself is shown.
     */
    isFacadeNavigationEnabled(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        if (this.isMapAdmin() ||
            !this._mapContext.getMappingVersion().facade_enabled ||
            this.getMapFacadeStyle() !== MAP_FACADE_STYLE_FACADE) {
            return false;
        }

        return this._mapContext.getVisibleFloors().some((floor: Floor) => !!floor.facade && !!floor.facade_navigation);
    }

    getMapNumberStyle(): string {
        return Cookies.get('map_number_style') ?? NUMBER_STYLE_ENEMY_FORCES;
    }

    setMapNumberStyle(numberStyle: string) {
        Cookies.set('map_number_style', numberStyle, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.MAPNUMBERSTYLE_CHANGED);
    }

    getKillZonesNumberStyle(): string {
        return Cookies.get('kill_zones_number_style') ?? NUMBER_STYLE_PERCENTAGE;
    }

    setKillZonesNumberStyle(numberStyle: string) {
        Cookies.set('kill_zones_number_style', numberStyle, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED);
    }

    getKillZonePathWeight(): number {
        let weight = parseInt(Cookies.get('kill_zone_path_weight'));

        // The cookie may be missing (e.g. cookie-less headless renders where secure cookies are rejected);
        // fall back to the default weight rather than returning NaN, which would draw invisible lines
        return isNaN(weight) ? c.map.polyline.killzonepath.weight : weight;
    }

    setKillZonePathWeight(weight: number) {
        Cookies.set('kill_zone_path_weight', weight, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.KILLZONEPATHWEIGHT_CHANGED, {weight: weight});
    }

    /**
     * @returns Whether the line between pulls follows how players walk rather than running straight
     */
    getKillZonePathWalked(): boolean {
        return Cookies.get('kill_zone_path_walked') !== '0';
    }

    setKillZonePathWalked(walked: boolean) {
        Cookies.set('kill_zone_path_walked', walked ? '1' : '0', cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.KILLZONEPATHWALKED_CHANGED, {walked: walked});
    }

    getPullsSidebarFloorSwitchVisibility(): boolean {
        return parseInt(Cookies.get('pulls_sidebar_floor_switch_visibility')) === 1;
    }

    /**
     * Sets whether to show floor switches in the pull sidebar
     */
    setPullsSidebarFloorSwitchVisibility(visible: boolean) {
        Cookies.set('pulls_sidebar_floor_switch_visibility', visible ? 1 : 0, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.PULLSSIDEBARFLOORSWITCHVISIBILITY_CHANGED);
    }

    getDungeonSpeedrunRequiredNpcsShowAllEnabled(): boolean {
        return parseInt(Cookies.get('dungeon_speedrun_required_npcs_show_all')) === 1;
    }

    /**
     * Sets whether to show all required enemies when viewing a speedrun
     */
    setDungeonSpeedrunRequiredNpcsShowAllEnabled(visible: boolean) {
        Cookies.set('dungeon_speedrun_required_npcs_show_all', visible ? 1 : 0, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.DUNGEONSPEEDRUNREQUIREDNPCSSHOWALL_CHANGED);
    }

    getEchoCursorsEnabled(): boolean {
        return parseInt(Cookies.get('echo_cursors_enabled')) === 1;
    }

    setEchoCursorsEnabled(enabled: boolean) {
        Cookies.set('echo_cursors_enabled', enabled ? 1 : 0, cookieDefaultAttributes);

        this.signal(StateManager.SIGNALS.ECHOCURSORSENABLED_CHANGED);
    }

    /**
     * Fetches a handler structure from a cookie
     */
    getPullGradientHandlers(): [number, string][] {
        let result: [number, string][] = [];

        let pullGradient = (this.getMapContext() as MapContextDungeonRoute).getPullGradient();
        if (typeof pullGradient !== 'undefined' && pullGradient.length > 0) {
            let handlers = pullGradient.split(',');
            for (let index in handlers) {
                if (handlers.hasOwnProperty(index)) {
                    let handler = handlers[index];
                    let values = handler.trim().split(' ');
                    // Only RGB values. The color may be missing entirely - a trailing comma, or a
                    // handler with no space in it, leaves values[1] undefined - so check for it
                    // before dereferencing rather than throwing on the way to drawing the map.
                    if (values.length > 1 && values[1].indexOf('#') === 0) {
                        result.push([parseInt(('' + values[0]).replace('%', '')), withoutAlpha(values[1])]);
                    } else {
                        console.warn('Invalid handler found:', handler);
                    }
                }
            }
        }

        // Not every stored pull_gradient is well-formed, so a route may well carry a gradient
        // from which nothing usable survives. pickHexFromHandlers() indexes handlers[0]
        // unconditionally, so an empty list is its own TypeError - fall back to the defaults.
        // A single handler is deliberately kept: it is reachable (grapick lets you remove stops
        // down to one) and works, since handlers[0] === handlers[length - 1] makes every weight
        // resolve to that one color. Replacing it would also feed the defaults back into grapick
        // on SettingsTabPull.activate(), overwriting the user's saved gradient on the next edit.
        if (result.length < 1) {
            result = c.map.editsidebar.pullGradient.defaultHandlers;
        }

        return result;
    }

    /**
     * Get a list of all map icon types.
     */
    getMapIconTypes(): any[] {
        return this.mapIconTypes;
    }

    /**
     * Updates the killzones in the local list to the list that was edited by the user.
     */
    updateKillZones(killZones: KillZone[]) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        let result = [];

        for (let index in killZones) {
            let killZone = killZones[index];

            let killzonenemies = [];
            for (let enemyIndex in killZone.enemies) {
                if (killZone.enemies.hasOwnProperty(enemyIndex)) {
                    killzonenemies.push({
                        enemy_id: killZone.enemies[enemyIndex]
                    });
                }
            }

            result.push({
                id: killZone.id,
                floor_id: killZone.floor_id,
                color: killZone.color,
                killzonenemies: killzonenemies,
                lat: killZone.layer !== null ? killZone.layer.getLatLng().lat : null,
                lng: killZone.layer !== null ? killZone.layer.getLatLng().lng : null,
            })
        }

        this.killZones = result;
    }

    /**
     * Returns true if the map is currently in admin mode, false if not.
     */
    isMapAdmin(): boolean {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        return this._mapContext instanceof MapContextMappingVersionEdit;
    }

    /**
     * Adds a snackbar to be displayed on the page (only works in map view!)
     *
     * @returns The created Snackbar's id.
     */
    addSnackbar(html: string, options: {compact?: boolean, onDomAdded?: ((snackbarId: string) => void) | null} = {}): string {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        // Increment and assign
        let snackbarId = `snackbar-${++this.snackbarsAdded}`;
        this.snackbarIds.push(snackbarId);

        this.signal(StateManager.SIGNALS.SNACKBAR_ADD, {
            id: snackbarId,
            html: html,
            compact: options.hasOwnProperty('compact') ? options.compact : false,
            onDomAdded: options.hasOwnProperty('onDomAdded') ? (typeof options.onDomAdded === 'function' ? options.onDomAdded : null) : null
        });

        return snackbarId;
    }

    /**
     * Removes a snackbar by its id
     */
    removeSnackbar(snackbarId: string) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        // Only if it exists
        if (_.indexOf(this.snackbarIds, snackbarId) !== -1) {
            this.signal(StateManager.SIGNALS.SNACKBAR_REMOVE, {
                id: snackbarId
            });

            this.snackbarIds = _.without(this.snackbarIds, snackbarId);
        }
    }

    sendMetric(category: number, tag: string, value: number = 1) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        ajaxRequest({
            type: 'POST',
            url: `/ajax/metric`,
            dataType: 'json',
            data: {
                category: category,
                tag: tag,
                value: value
            }
        });
    }

    sendMetricForDungeonRoute(category: number, tag: string, value: number = 1) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        this.sendMetricForPublicKey(this._mapContext.getPublicKey(), category, tag, value);
    }

    /**
     * Sends a metric for one route of a page that shows several.
     */
    sendMetricForPublicKey(publicKey: string, category: number, tag: string, value: number = 1) {
        console.assert(this instanceof StateManager, 'this is not a StateManager', this);

        ajaxRequest({
            type: 'POST',
            url: `/ajax/metric/route/${publicKey}`,
            dataType: 'json',
            data: {
                category: category,
                tag: tag,
                value: value
            }
        });
    }
}
