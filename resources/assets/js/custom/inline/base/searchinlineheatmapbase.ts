import {USER_ROLE_ADMIN, USER_ROLE_INTERNAL_TEAM, cookieDefaultAttributes} from '../../constants.ts';
import type {HeatmapFloorData} from '../../mapplugins/heatplugin.ts';
import {SearchInlineBase} from './searchinlinebase.ts';

/** The heatmap endpoint's answer. */
export interface HeatmapSearchResponse {
    data: HeatmapFloorData[];
    data_type: string;
    run_count: number;
    weight_max: number | null;
    grid_size_x: number;
    grid_size_y: number;
    /** The Raider.IO URL the data came from. */
    url?: string;
}

export interface HeatmapSearchBaseOptions {
    stateCookie: string;
    /** Width in pixels from which the sidebar starts opened; null keeps it closed. */
    defaultState: number | null;
    hideOnMove: boolean | null;
    currentFiltersSelector: string;
    loaderSelector: string;
    passThroughEverything: boolean;
    showDataSourceSnackbar: boolean;
    minSamplesRequiredMin: number;
    minSamplesRequiredMax: number;
    enabledStateCookie: string;
    enabledStateSelector: string;
    filterMinSamplesRequiredSelector: string;
    filterCollapseNames: string[];
    filterCookiePrefix: string;
    leafletHeatOptionsMinOpacitySelector: string;
    leafletHeatOptionsMaxZoomSelector: string;
    leafletHeatOptionsMaxSelector: string;
    leafletHeatOptionsRadiusSelector: string;
    leafletHeatOptionsBlurSelector: string;
    leafletHeatOptionsGradientSelector: string;
    leafletHeatOptionsPaneSelector: string;
    sidebarSelector: string;
    sidebarToggleSelector: string;
    sidebarScrollSelector: string;
    anchor: string;
    edit: boolean;
}

/**
 * The sidebar of a heatmap: everything but the filters it offers, which a subclass creates in _createFilters().
 */
export class SearchInlineHeatmapBase<TOptions extends HeatmapSearchBaseOptions = HeatmapSearchBaseOptions> extends SearchInlineBase {
    declare options: TOptions;
    declare sidebar: Sidebar;
    declare initializing: boolean;
    declare _draggable: null;
    declare map: DungeonMap;

    constructor(id: string, bladePath: string, options: TOptions) {
        super(new SearchHandlerHeatmap($.extend({}, {
            loaderSelector: options.loaderSelector,
        }, options)), id, bladePath, options);

        this.sidebar = new Sidebar(options);
        this.initializing = true;

        this._draggable = null;

        // Previous search params are used to prevent searching for the same thing multiple times for no reason
        this._previousSearchParams = null;

        this.filters = this._createFilters();

        // This will allow someone to bypass all UI elements and fully control the filters through parameters
        if (this.options.passThroughEverything) {
            for (let key in this.filters) {
                // If the filter uses the DOM, tell it to not to and just pass through everything - save values internally
                if (typeof (this.filters[key] as any).setPassThrough === 'function') {
                    (this.filters[key] as any).setPassThrough(true);
                }
            }
        }

        let state = getState();
        if (state.userHasRole(USER_ROLE_ADMIN) || state.userHasRole(USER_ROLE_INTERNAL_TEAM)) {
            this.filters['minSamplesRequired'] = new SearchFilterMinSamplesRequired(this.options.filterMinSamplesRequiredSelector, this._search.bind(this), this.options.minSamplesRequiredMin, this.options.minSamplesRequiredMax);
        }

        this._setupFilterCollapseCookies();
        this._setupLeafletHeatOptions();
    }

    /**
     * @returns The filters this sidebar offers, keyed by the request parameter they fill.
     */
    protected _createFilters(): Record<string, SearchFilter> {
        console.error('SearchInlineHeatmapBase::_createFilters() must be implemented by a subclass');

        return {};
    }

    /**
     * Applies the side effects of the filters that were just restored without firing their change events. Restoring
     * a radio doesn't fire its change event, so whatever its change handler shows or hides must be applied by hand.
     */
    protected _applyFilterVisibility() {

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

    _setupLeafletHeatOptions() {

        (new HeatOptionMinOpacityHandler(0, 1)).apply(this.options.leafletHeatOptionsMinOpacitySelector, {
            onFinish: this._redrawHeatmap.bind(this)
        });
        (new HeatOptionMaxZoomHandler(1, 30)).apply(this.options.leafletHeatOptionsMaxZoomSelector, {
            onFinish: this._redrawHeatmap.bind(this)
        });
        (new HeatOptionMaxHandler(0, 20)).apply(this.options.leafletHeatOptionsMaxSelector, {
            onFinish: this._redrawHeatmap.bind(this)
        });
        (new HeatOptionRadiusHandler(0, 50)).apply(this.options.leafletHeatOptionsRadiusSelector, {
            onFinish: this._redrawHeatmap.bind(this)
        });
        (new HeatOptionBlurHandler(0, 30)).apply(this.options.leafletHeatOptionsBlurSelector, {
            onFinish: this._redrawHeatmap.bind(this)
        });
        $(this.options.leafletHeatOptionsGradientSelector).on('change', this._redrawHeatmap.bind(this));
        $(this.options.leafletHeatOptionsPaneSelector).on('change', this._redrawHeatmap.bind(this));
    }

    _redrawHeatmap() {
        let options = {
            minOpacity: parseFloat($(this.options.leafletHeatOptionsMinOpacitySelector).val() as string),
            maxZoom: parseFloat($(this.options.leafletHeatOptionsMaxZoomSelector).val() as string),
            max: parseFloat($(this.options.leafletHeatOptionsMaxSelector).val() as string),
            radius: parseInt($(this.options.leafletHeatOptionsRadiusSelector).val() as string),
            blur: parseInt($(this.options.leafletHeatOptionsBlurSelector).val() as string),
            gradient: JSON.parse($(this.options.leafletHeatOptionsGradientSelector).val() as string),
            pane: $(this.options.leafletHeatOptionsPaneSelector).val(),
        };
        console.log('Redrawing heatmap', options);
        getState().getDungeonMap().pluginHeat.setOptions(options);
    }

    /**
     * Makes sure that if week 1 and 7 are selected, all weeks in between are selected as well.
     */
    protected _selectWeeksInBetween(selector: string) {
        let $select = $(selector);
        let val = ($select.val() as string[]);
        let min = parseInt(val[0]), max = parseInt(val[val.length - 1]);
        let weeks: number[] = [];
        for (let i = min; i <= max; i++) {
            weeks.push(i);
        }
        $select.val(weeks as unknown as string[]);
    }

    activate() {
        super.activate();
        console.assert(this instanceof SearchInlineHeatmapBase, 'this is not a SearchInlineHeatmapBase', this);

        let self = this;

        this.map = getState().getDungeonMap();

        let $enabledState = $(this.options.enabledStateSelector);
        $enabledState.on('change', function () {
            let enabled = $(this).is(':checked');
            self._toggleHeatmap(enabled);
        });

        this._toggleHeatmap($enabledState.is(':checked'));

        this.sidebar.activate();

        if (this.options.defaultState! > 1 && $('#map').width()! > this.options.defaultState!) {
            this.sidebar.showSidebar();
        }

        // The filters were just restored from the URL by super.activate(). Restoring a radio doesn't fire its
        // change event, so its side effects must be applied by hand - otherwise the filters that don't apply to
        // the restored value stay enabled and end up back in the URL, while their containers stay hidden.
        this._applyFilterVisibility();

        this.initializing = false;
        this._search();
    }

    searchWithFilters(filters: Record<string, string>) {
        this._restoreFiltersFromQueryParams(filters);

        // Same as in activate(): restoring a radio doesn't fire its change event, so its side effects must be applied
        // before we build the search params from the filters.
        this._applyFilterVisibility();

        this._search();

        // Make sure the select dropdowns are updated properly - external changes don't cause a UI refresh
        refreshSelectPickers();
    }

    _toggleHeatmap(enabled: boolean) {
        console.assert(this instanceof SearchInlineHeatmapBase, 'this is not a SearchInlineHeatmapBase', this);
        this.map.pluginHeat.toggle(enabled);

        Cookies.set(this.options.enabledStateCookie, (enabled ? 1 : 0) + '', cookieDefaultAttributes);
    }

    protected _search() {
        console.assert(this instanceof SearchInlineHeatmapBase, 'this is not a SearchInlineHeatmapBase', this);

        if (this.initializing) {
            return;
        }

        super._search({
            success: function (json: HeatmapSearchResponse) {
                getState().getDungeonMap().pluginHeat.setRawLatLngsPerFloor(
                    json.data,
                    json.data_type,
                    json.run_count,
                    json.weight_max,
                    json.grid_size_x,
                    json.grid_size_y,
                );

                if (json.hasOwnProperty('url')) {
                    console.log(json.url);
                }
            },
        }, {
            dungeonId: getState().getMapContext().getDungeon().id
        }, ['dungeonId']);
    }

    cleanup() {
        console.assert(this instanceof SearchInlineHeatmapBase, 'this is not a SearchInlineHeatmapBase', this);

    }
}
