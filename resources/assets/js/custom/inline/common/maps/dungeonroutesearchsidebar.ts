import {ajaxRequest} from '../../../ajaxrequest.ts';
import {c, cookieDefaultAttributes} from '../../../constants.ts';
import {DungeonRouteSearchEnemySelection} from '../../../mapstate/enemyselection/dungeonroutesearchenemyselection.ts';
import {EnemySelection} from '../../../mapstate/enemyselection/enemyselection.ts';
import {Enemy} from '../../../models/enemy.ts';
import {RouteOverlayManager} from '../../../routeoverlay/routeoverlaymanager.ts';
import {getEnemyMapObjectGroup, getHandlebarsDefaultVariables} from '../../../util.ts';
import {SearchInlineBase} from '../../base/searchinlinebase.ts';
import {PickerDungeonRoute} from '../dungeonroute/pickerdungeonroute.ts';
import type {PickerDungeonRouteRow} from '../dungeonroute/pickerdungeonroute.ts';
import {CommonMapsDungeonRouteCompare} from './dungeonroutecompare.ts';
import type {DungeonRouteProperties} from '../../../mapcontext/mapcontextdungeonroute.ts';

export interface DungeonRouteSearchOptions {
    searchUrl: string;
    /** With :publicKey in place of the route's public key. */
    mapContextUrl: string;
    stateCookie: string;
    defaultState: number;
    hideOnMove: boolean;
    currentFiltersSelector: string;
    loaderSelector: string;
    keyLevelMin: number;
    keyLevelMax: number;
    enabledStateCookie: string;
    enabledStateSelector: string;
    filterKeyLevelSelector: string;
    filterTitleSelector: string;
    filterUsernameSelector: string;
    filterCookiePrefix: string;
    sidebarSelector: string;
    sidebarToggleSelector: string;
    sidebarSearchResultSelector: string;
    fallbackImageBaseUrl: string;
    anchor: string;
    edit: boolean;
    filterCollapseNames: string[];
    /** Present when several routes may be shown together */
    routeCompare?: DungeonRouteSearchRouteCompareOptions;
}

export interface DungeonRouteSearchRouteCompareOptions {
    maxRoutes: number;
    /** Only routes on the page's mapping version may be shown together */
    mappingVersionId: number;
    /** The compare page, with compareUrlRouteKeys in place of the routes' public keys */
    compareUrl: string;
    compareUrlRouteKeys: string;
    /** The compare page's query parameter naming the routes switched off */
    hiddenQueryParameter: string;
    /** The link to the compare page of the ticked routes, hidden while fewer than two are ticked */
    compareLinkSelector: string;
}

export class CommonMapsDungeonRouteSearchSidebar extends SearchInlineBase {
    declare options: DungeonRouteSearchOptions;
    declare sidebar: Sidebar;
    declare initializing: boolean;
    declare _draggable: null;
    declare map: DungeonMap;
    declare enemySelectionMapState: DungeonRouteSearchEnemySelection;
    /** By public key. */
    declare dungeonRouteCache: Record<string, DungeonRouteProperties>;
    declare selectedPublicKey: string | null;
    declare enabled: boolean;
    declare routeCompare: DungeonRouteSearchRouteCompareOptions | null;
    declare selectedPublicKeys: string[];
    declare routeOverlayManager: RouteOverlayManager | null;
    declare _loadingPublicKeys: Record<string, boolean>;

    constructor(id: string, bladePath: string, options: DungeonRouteSearchOptions) {
        super(new SearchHandlerDungeonRouteSearch(options), id, bladePath, options);

        this.sidebar = new Sidebar(options);
        this.initializing = true;

        this._draggable = null;

        // Previous search params are used to prevent searching for the same thing multiple times for no reason
        this._previousSearchParams = null;

        this.filters = {
            'keyLevel': new SearchFilterMythicLevel(this.options.filterKeyLevelSelector, this._search.bind(this), this.options.keyLevelMin, this.options.keyLevelMax),
            'title': new SearchFilterTitle(this.options.filterTitleSelector, this._search.bind(this)),
            'username': new SearchFilterUser(this.options.filterUsernameSelector, this._search.bind(this)),
            'includedEnemies': new SearchFilterIncludedEnemies(this._search.bind(this)),
            'excludedEnemies': new SearchFilterExcludedEnemies(this._search.bind(this)),
            // 'offset': new SearchFilterInputText(this.options.filterOffsetSelector, this._search.bind(this)),
            // 'offset': new SearchFilterInputText(this.options.filterOffsetSelector, this._search.bind(this)),
        };

        this.dungeonRouteCache = {};
        /** The public key of the route picked in the search results */
        this.selectedPublicKey = null;
        /** Whether the picked route is shown on the map */
        this.enabled = true;

        this.routeCompare = this.options.routeCompare ?? null;
        /** While several routes may be shown: the picked ones, in the order they were picked */
        this.selectedPublicKeys = [];
        /** Draws the picked routes once more than one is picked */
        this.routeOverlayManager = null;
        /** The routes whose map context is being fetched */
        this._loadingPublicKeys = {};

        this._setupFilterCollapseCookies();
    }

    _setupFilterCollapseCookies() {
        // Return early if we don't have the required options
        if (typeof this.options.filterCookiePrefix === 'undefined' || this.options.filterCookiePrefix === null ||
            typeof this.options.filterCollapseNames === 'undefined' || this.options.filterCollapseNames.length === 0) {
            return;
        }

        let self = this;

        for (let key in this.options.filterCollapseNames) {
            let collapseName = this.options.filterCollapseNames[key];

            // Only if there's actually an accordeon for this filter
            let $collapse = $(`#filter_accordeon_${collapseName}`);
            if ($collapse.length > 0) {
                $collapse.on('shown.bs.collapse', function () {
                    Cookies.set(self.options.filterCookiePrefix + collapseName, '1', cookieDefaultAttributes);
                }).on('hidden.bs.collapse', function () {
                    Cookies.set(self.options.filterCookiePrefix + collapseName, '0', cookieDefaultAttributes);
                });
            }
        }
    }

    /**
     *
     */
    activate() {
        // Set the filter values prior to activating them (can't do this before since the map won't be initialized)
        let enemyMapObjectGroup = getEnemyMapObjectGroup();
        (this.filters.includedEnemies as SearchFilterIncludedEnemies).enemyMapObjectGroup = enemyMapObjectGroup;
        (this.filters.excludedEnemies as SearchFilterExcludedEnemies).enemyMapObjectGroup = enemyMapObjectGroup;

        super.activate();
        console.assert(this instanceof CommonMapsDungeonRouteSearchSidebar, 'this is not a CommonMapsDungeonRouteSearchSidebar', this);

        this.map = getState().getDungeonMap();

        if (this.routeCompare !== null) {
            this.routeOverlayManager = this._createRouteOverlayManager(this.map, this.routeCompare.maxRoutes);
            this.map.routeOverlayManager = this.routeOverlayManager;
            this.routeOverlayManager.register(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this, this._refreshCompareLink.bind(this));
        }

        let self = this;

        let $enabledState = $(this.options.enabledStateSelector);
        $enabledState.on('change', function () {
            let enabled = $(this).is(':checked');
            self._toggleDungeonRouteSearch(enabled);
        });

        this._toggleDungeonRouteSearch($enabledState.is(':checked'));

        this.sidebar.activate();

        if (this.options.defaultState > 1 && $('#map').width()! > this.options.defaultState) {
            this.sidebar.showSidebar();
        }

        this.initializing = false;
        this._search();

        this.enemySelectionMapState = new DungeonRouteSearchEnemySelection(this.map, null);
        this.map.setMapState(
            this.enemySelectionMapState
        );
        this.enemySelectionMapState.register(EnemySelection.SIGNALS.ENEMYSELECTION_ENEMYSELECTED, this, this._enemySelected.bind(this));
    }

    /**
     * @protected
     */
    _createRouteOverlayManager(map: DungeonMap, maxRoutes: number): RouteOverlayManager {
        return new RouteOverlayManager(map, maxRoutes);
    }

    searchWithFilters(filters: Record<string, string>) {
        this._restoreFiltersFromQueryParams(filters);

        this._search();

        // Make sure the select dropdowns are updated properly - external changes don't cause a UI refresh
        refreshSelectPickers();
    }


    /**
     * Triggered when an enemy was selected by the user when edit mode was enabled.
     * @param enemySelectedEvent The event that was triggered when an enemy was selected (or de-selected).
     * Will add/remove the enemy to the list to be redrawn.
     */
    _enemySelected(enemySelectedEvent: {data: {enemy: SearchEnemy, ignorePackBuddies: boolean}}) {
        let enemy = enemySelectedEvent.data.enemy;
        let ignorePackBuddies = enemySelectedEvent.data.ignorePackBuddies;
        console.assert(enemy instanceof Enemy, 'enemy is not an Enemy', enemy);

        // If the enemy was part of a pack..
        if (enemy.enemy_pack_id !== 0 && !ignorePackBuddies) {
            let packBuddies = enemy.getPackBuddies();
            packBuddies.push(enemy);
            // Add all enemies in the pack to this killzone as well
            for (let i = 0; i < packBuddies.length; i++) {
                let packBuddy = packBuddies[i];
                // If we should couple the enemy in addition to our own..
                if (packBuddy.enemy_pack_id === enemy.enemy_pack_id) {
                    // Remove it too if we should
                    this._toggleEnemy((packBuddy as SearchEnemy));
                }
            }
        } else {
            this._toggleEnemy(enemy);
        }
    }

    /**
     * Cycles the enemy through normal, included and excluded.
     *
     * @private
     */
    _toggleEnemy(enemy: SearchEnemy) {
        if (!enemy.isIncluded() && !enemy.isExcluded()) {
            enemy.setIncluded(true);
        } else if (enemy.isIncluded()) {
            enemy.setIncluded(false);
            enemy.setExcluded(true);
        } else {
            enemy.setExcluded(false);
        }
    }

    /**
     * Shows or hides the route picked in the search results on the map. The pick itself is kept, so enabling the
     * search again brings that route back.
     *
     * @private
     */
    _toggleDungeonRouteSearch(enabled: boolean) {
        console.assert(this instanceof CommonMapsDungeonRouteSearchSidebar, 'this is not a CommonMapsDungeonRouteSearchSidebar', this);
        this.enabled = enabled;

        Cookies.set(this.options.enabledStateCookie, (enabled ? 1 : 0) + '', cookieDefaultAttributes);

        if (this.routeCompare !== null) {
            this._showSelectedRoutes();
            return;
        }

        if (this.selectedPublicKey === null) {
            return;
        }

        if (enabled) {
            this._showDungeonRoute(this.selectedPublicKey);
        } else {
            (getState().getMapContext() as MapContextDungeonRouteSearch).setDungeonRoute(null);
        }
    }

    _search() {
        console.assert(this instanceof CommonMapsDungeonRouteSearchSidebar, 'this is not a CommonMapsDungeonRouteSearchSidebar', this);

        if (this.initializing) {
            return;
        }

        let self = this;

        super._search({
            success: function (response: PickerDungeonRouteRow[], textStatus: string, xhr: JQuery.jqXHR) {
                self._renderSearchResults(xhr.status === 200 ? response : null);
            },
        }, {}, ['dungeonId']);
    }

    /**
     * Renders the found routes as the rows of the route picker, with a radio to show one of them on the map, or a
     * checkbox per route when several may be shown together.
     *
     * @param rows The found routes, shaped as /ajax/routes rows; null when none were found.
     * @private
     */
    _renderSearchResults(rows: PickerDungeonRouteRow[] | null) {
        let self = this;
        let $searchResultsContainer = $(this.options.sidebarSearchResultSelector);
        let template = Handlebars.templates['map_sidebar_dungeon_route_search_results'];
        let rowTemplate = Handlebars.templates['dungeonroute_picker_row'];

        $searchResultsContainer.html(
            template($.extend({}, getHandlebarsDefaultVariables(), {
                search_results: rows === null ? false : rows.map(function (row) {
                    return rowTemplate($.extend({}, getHandlebarsDefaultVariables(),
                        new PickerDungeonRoute(row).toTemplateData(self.options.fallbackImageBaseUrl),
                        self._getRowInputTemplateData(row)));
                }).join(''),
            }))
        );

        if (rows === null && this.routeCompare !== null) {
            this.selectedPublicKeys = [];
            this._showSelectedRoutes();
        } else if (rows === null) {
            this._loadDungeonRoute(null);
        } else {
            this._activateSearchResults($searchResultsContainer);
        }
    }

    /**
     * Properly activates search results and loads the correct dungeon route if applicable.
     *
     * @private
     */
    _activateSearchResults($searchResultsContainer: JQuery) {
        console.assert(this instanceof CommonMapsDungeonRouteSearchSidebar, 'this is not a CommonMapsDungeonRouteSearchSidebar', this);

        let self = this;

        if (this.routeCompare !== null) {
            this._activateSelectableSearchResults($searchResultsContainer);
            return;
        }

        $searchResultsContainer.find('.route_picker_checkbox').on('click', function () {
            self._loadDungeonRoute($(this).closest('.route_picker_row'));
        });

        let publicKey = this.selectedPublicKey;
        let $currentlySelectedRoute = $searchResultsContainer.find('.route_picker_row').filter(function () {
            return $(this).attr('data-public-key') === publicKey;
        }).first();

        // Ensure that the correct route is selected still after refreshing the list of routes
        if ($currentlySelectedRoute.length === 0) {
            this._loadDungeonRoute(null);
        } else {
            // Force to re-select the route (and not unselect it again)
            this._loadDungeonRoute($currentlySelectedRoute, true);
        }
    }

    /**
     * @param row One of the found routes
     * @returns The variables of the row's input in the dungeonroute_picker_row template
     * @private
     */
    _getRowInputTemplateData(row: PickerDungeonRouteRow): object {
        if (this.routeCompare === null) {
            return {is_radio: true, input_name: 'dungeonroute_search_route'};
        }

        let isOtherMappingVersion = row.mapping_version_id !== this.routeCompare.mappingVersionId;

        return {
            is_radio: false,
            input_name: 'dungeonroute_search_route',
            is_disabled: isOtherMappingVersion,
            disabled_title: isOtherMappingVersion ? lang.get('js.dungeonroute_search_compare_other_mapping_version') : '',
        };
    }

    /**
     * Lets each row be picked on its own, and keeps the picked routes that were found again.
     *
     * @private
     */
    _activateSelectableSearchResults($searchResultsContainer: JQuery) {
        let self = this;

        $searchResultsContainer.find('.route_picker_checkbox:not(:disabled)').on('click', function (event) {
            self._toggleSelectedRoute($(this).closest('.route_picker_row'), event);
        });

        let listedPublicKeys = $searchResultsContainer.find('.route_picker_row').filter(function () {
            return !$(this).find('.route_picker_checkbox').prop('disabled');
        }).map(function () {
            return $(this).attr('data-public-key');
        }).get();

        this.selectedPublicKeys = this.selectedPublicKeys.filter(publicKey => listedPublicKeys.includes(publicKey));
        this._refreshSelectedRows();
        this._showSelectedRoutes();
    }

    /**
     * @param event The click on the row's checkbox
     * @private
     */
    _toggleSelectedRoute($row: JQuery, event: JQuery.ClickEvent) {
        let publicKey = $row.attr('data-public-key')!;
        let index = this.selectedPublicKeys.indexOf(publicKey);

        if (index !== -1) {
            this.selectedPublicKeys.splice(index, 1);
        } else if (this.selectedPublicKeys.length >= this._getMaxRoutes()) {
            event.preventDefault();
            this._refreshSelectedRows();
            showWarningNotification(lang.get('js.dungeonroute_search_compare_max_routes', {max: String(this._getMaxRoutes())}));
            return;
        } else {
            this.selectedPublicKeys.push(publicKey);
        }

        this._refreshSelectedRows();
        this._showSelectedRoutes();
    }

    /**
     * @private
     */
    _getMaxRoutes(): number {
        return Math.min(this.routeCompare!.maxRoutes, c.map.routeOverlay.slots.length);
    }

    /**
     * @private
     */
    _refreshSelectedRows() {
        let selectedPublicKeys = this.selectedPublicKeys;

        $(this.options.sidebarSearchResultSelector).find('.route_picker_row').each(function () {
            let isSelected = selectedPublicKeys.includes($(this).attr('data-public-key')!);
            $(this).toggleClass('route_picker_row_selected', isSelected);
            $(this).find('.route_picker_checkbox').prop('checked', isSelected);
        });
    }

    /**
     * Shows the picked routes: one as the map's own route, as a single pick always was, two or more as overlays in
     * their own colours. Fetches the map context of a route the first time, and is called again once it is in.
     *
     * @private
     */
    _showSelectedRoutes() {
        let mapContext = (getState().getMapContext() as MapContextDungeonRouteSearch);
        let manager = this.routeOverlayManager;
        let publicKeys = this.selectedPublicKeys;

        if (manager !== null) {
            let overlays = manager.getOverlays();
            for (let i = 0; i < overlays.length; i++) {
                if (!publicKeys.includes(overlays[i].getPublicKey())) {
                    manager.remove(overlays[i].getPublicKey());
                }
            }
        }
        this._refreshCompareLink();

        if (!this.enabled) {
            manager?.setEnabled(false);
            mapContext.setDungeonRoute(null);
            return;
        }

        for (let i = 0; i < publicKeys.length; i++) {
            let dungeonRoute = this.dungeonRouteCache[publicKeys[i]] ?? null;
            if (dungeonRoute === null) {
                this._fetchDungeonRoute(publicKeys[i]);
            } else if (manager !== null && !manager.has(publicKeys[i])) {
                manager.add(dungeonRoute);
            }
        }

        if (publicKeys.length >= 2) {
            mapContext.setDungeonRoute(null);
            manager?.setEnabled(true);
        } else {
            manager?.setEnabled(false);
            mapContext.setDungeonRoute(publicKeys.length === 1 ? (this.dungeonRouteCache[publicKeys[0]] ?? null) : null);
        }
    }

    /**
     * Points the compare link at the ticked routes, or hides it while fewer than two are ticked.
     *
     * @private
     */
    _refreshCompareLink() {
        let url = this._getCompareUrl();

        $(this.routeCompare!.compareLinkSelector)
            .prop('hidden', url === null)
            .attr('href', url ?? '#');
    }

    /**
     * @returns The compare page of the ticked routes, in the order of their colours, with the ones
     * switched off in the legend named as hidden; null while fewer than two are ticked
     * @private
     */
    _getCompareUrl(): string | null {
        let selectedPublicKeys = this.selectedPublicKeys;
        if (selectedPublicKeys.length < 2) {
            return null;
        }

        let overlays = (this.routeOverlayManager?.getOverlays() ?? [])
            .filter(overlay => selectedPublicKeys.includes(overlay.getPublicKey()));
        let overlayPublicKeys = overlays.map(overlay => overlay.getPublicKey());
        // A route still being fetched has no colour yet, and goes last
        let publicKeys = overlayPublicKeys.concat(selectedPublicKeys.filter(publicKey => !overlayPublicKeys.includes(publicKey)));

        let url = this.routeCompare!.compareUrl.replace(this.routeCompare!.compareUrlRouteKeys, publicKeys.join(','));
        let hiddenPublicKeys = overlays.filter(overlay => !overlay.isVisible()).map(overlay => overlay.getPublicKey());

        return hiddenPublicKeys.length === 0 ? url :
            CommonMapsDungeonRouteCompare.getUrlWithHiddenPublicKeys(url, this.routeCompare!.hiddenQueryParameter, hiddenPublicKeys);
    }

    /**
     * @private
     */
    _fetchDungeonRoute(publicKey: string) {
        if (this._loadingPublicKeys[publicKey]) {
            return;
        }
        this._loadingPublicKeys[publicKey] = true;

        let self = this;
        ajaxRequest<DungeonRouteProperties>({
            type: 'GET',
            url: this.options.mapContextUrl.replace(':publicKey', publicKey),
            success: function (json) {
                delete self._loadingPublicKeys[publicKey];
                self.dungeonRouteCache[publicKey] = json;
                self._showSelectedRoutes();
            },
            error: function () {
                delete self._loadingPublicKeys[publicKey];
            },
        });
    }

    /**
     *
     */
    cleanup() {
        console.assert(this instanceof CommonMapsDungeonRouteSearchSidebar, 'this is not a CommonMapsDungeonRouteSearchSidebar', this);

        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);
    }

    /**
     *
     * @private
     */
    _loadDungeonRoute($row: JQuery | null, force: boolean = false) {
        let publicKey = $row?.attr('data-public-key') ?? null;
        let unset = this.selectedPublicKey === publicKey && !force;

        let $rows = $(this.options.sidebarSearchResultSelector).find('.route_picker_row');
        $rows.removeClass('route_picker_row_selected');
        $rows.find('.route_picker_checkbox').prop('checked', false);

        if (publicKey === null || unset) {
            this.selectedPublicKey = null;
            (getState().getMapContext() as MapContextDungeonRouteSearch).setDungeonRoute(null);
            return;
        }

        this.selectedPublicKey = publicKey;
        $row!.addClass('route_picker_row_selected');
        $row!.find('.route_picker_checkbox').prop('checked', true);

        if (this.enabled) {
            this._showDungeonRoute(publicKey);
        }
    }

    /**
     * Shows a route on the map, fetching its map context the first time.
     *
     * @private
     */
    _showDungeonRoute(publicKey: string) {
        let mapContext = (getState().getMapContext() as MapContextDungeonRouteSearch);

        if (this.dungeonRouteCache[publicKey]) {
            mapContext.setDungeonRoute(this.dungeonRouteCache[publicKey]);
            return;
        }

        let self = this;
        ajaxRequest<DungeonRouteProperties>({
            type: 'GET',
            url: this.options.mapContextUrl.replace(':publicKey', publicKey),
            success: function (json) {
                self.dungeonRouteCache[publicKey] = json;

                // The pick may have changed, or the search been disabled, while this was loading
                if (self.enabled && self.selectedPublicKey === publicKey) {
                    mapContext.setDungeonRoute(json);
                }
            }
        });
    }
}
