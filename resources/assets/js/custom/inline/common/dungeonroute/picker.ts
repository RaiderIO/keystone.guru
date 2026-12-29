import {ajaxRequest} from '../../../ajaxrequest.ts';
import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {SearchInlineBase} from '../../base/searchinlinebase.ts';
import {DrawerDialog} from '../drawer/drawerdialog.ts';
import type {PickerDungeonRouteRow} from './pickerdungeonroute.ts';

export interface CommonDungeonRoutePickerOptions {
    /** The .offcanvas element of the drawer. */
    drawerSelector: string;
    /** Clicking any matching element opens the drawer. */
    openButtonSelector: string | null;
    titleSearchSelector: string;
    dungeonSelectSelector: string;
    affixSelectSelector: string;
    attributesSelectSelector: string;
    requirementsSelectSelector: string;
    tagsSelectSelector: string;
    /** The <ul> the route rows are rendered into. */
    listSelector: string;
    loadingSelector: string;
    emptySelector: string;
    /** Puts every filter back on the value the drawer started with. */
    clearFiltersSelector: string;
    errorSelector: string;
    previousSelector: string;
    nextSelector: string;
    rangeSelector: string;
    /** Says how many routes are ticked. */
    selectionSelector: string;
    /** Says why no more routes can be ticked. */
    fullSelector: string;
    confirmButtonSelector: string;
    /** Tick box ticking every route of the listed page; null when the drawer has none. */
    selectPageSelector: string | null;
    /** Polite live region. */
    statusSelector: string;
    /** Server-side paged route list (DataTables protocol). */
    listUrl: string;
    pageSize: number;
    /** Sent with every list request, selects where the routes come from. */
    sourceParameters: Record<string, any>;
    /** Sent with every list request, the constraints the user cannot change. */
    lockedParameters: Record<string, any>;
    /** Routes already in the target. */
    existingPublicKeys: string[];
    /** Most routes the target may hold, null for no limit. */
    max: number | null;
    /** Most routes of one dungeon the target may hold, null for no limit. */
    maxPerDungeon: number | null;
    /** The dungeon of each route already in the target, by public key. */
    existingDungeonIds: Record<string, number>;
    /** Lang key prefix of the confirm button's wording, e.g. dungeonroute_picker_add. */
    actionKeyPrefix: string;
    /** Where the ticked routes are sent; null leaves acting on them to the host. */
    actionUrl: string | null;
    actionFieldName: string;
    /** HTTP method the ticked routes are sent with. */
    actionMethod: string;
    /** Whether the user confirms once more before the routes are sent. */
    confirmsAction: boolean;
    /** Whether the action removes the routes from the source, so they are gone rather than "already in the target" afterwards. */
    removesActedRoutes: boolean;
    /** Field of the response holding the public keys actually acted on; null when every sent route is acted on. */
    actedFieldName: string | null;
    fallbackImageBaseUrl: string;
    /** Whether the rows show the tags of their route. */
    showTags?: boolean;
    /** Affixes per affix group id, for the filter's icons. */
    affixGroups: Record<string, {class: string, name: string}[]>;
}

export interface CommonDungeonRoutePickerResult {
    publicKeys: string[];
    /** The listed routes the public keys were ticked on. */
    dungeonRoutes: PickerDungeonRoute[];
    /** What the action url answered; null when the drawer sent nothing. */
    response: any;
}

type PickerState = 'loading' | 'loaded' | 'empty' | 'error';

export type CommonDungeonRoutePickerCallback = (result: CommonDungeonRoutePickerResult) => void;

/**
 * Side drawer listing the source's routes, page by page, to tick and act on in one go. It knows nothing about
 * the target beyond the options: it fires `dungeonroutepicker:confirmed` on the drawer element (and calls every
 * onConfirmed() callback) with a CommonDungeonRoutePickerResult, so the host can store the routes and show its
 * toast.
 */
export class CommonDungeonRoutePicker extends SearchInlineBase {

    declare options: CommonDungeonRoutePickerOptions;
    declare dialog: DrawerDialog;
    declare _listIsStale: boolean;
    declare _state: PickerState;
    declare _page: number;
    declare _total: number;
    declare _saving: boolean;
    declare _failed: boolean;
    declare _previousFilterParams: string | null;
    declare _existing: Set<string>;
    declare _existingDungeonIds: Record<string, number>;
    declare _selected: string[];
    declare _dungeonRoutes: Record<string, PickerDungeonRoute>;
    declare _onConfirmedCallbacks: CommonDungeonRoutePickerCallback[];
    declare _initialFilterValues: Record<string, string | string[]>;

    constructor(id: string, bladePath: string, options: CommonDungeonRoutePickerOptions) {
        super(new SearchHandlerDungeonRoutePicker(options), id, bladePath, options);

        this.dialog = new DrawerDialog({
            drawerSelector: options.drawerSelector,
            openButtonSelector: options.openButtonSelector,
            confirmButtonSelector: options.confirmButtonSelector,
            statusSelector: options.statusSelector,
        });

        let onFilterChanged = this._onFilterChanged.bind(this);
        this.filters = {
            'title': new SearchFilterTitle(options.titleSearchSelector, onFilterChanged),
            'dungeon': new SearchFilterInputChange(options.dungeonSelectSelector, onFilterChanged),
            'affixes': new SearchFilterInputChange(options.affixSelectSelector, onFilterChanged),
            'attributes': new SearchFilterInputChange(options.attributesSelectSelector, onFilterChanged),
            'requirements': new SearchFilterInputChange(options.requirementsSelectSelector, onFilterChanged),
            'tags': new SearchFilterInputChange(options.tagsSelectSelector, onFilterChanged),
        };

        this._listIsStale = false;
        this._state = 'empty';
        this._page = 0;
        this._total = 0;
        this._saving = false;
        this._failed = false;
        /** The filter values of the last search, without its paging */
        this._previousFilterParams = null;
        this._existing = new Set(this.options.existingPublicKeys || []);
        this._existingDungeonIds = Object.assign({}, this.options.existingDungeonIds || {});
        /** Ticked public keys, in the order they were ticked */
        this._selected = [];
        /** Every listed or ticked route, by public key */
        this._dungeonRoutes = {};
        this._onConfirmedCallbacks = [];
        /** Every filter's value when the drawer was activated, by filter name */
        this._initialFilterValues = {};
    }

    activate() {
        super.activate();

        this._decorateAffixOptions();

        this.dialog.activate();
        this.dialog.onFirstShow(this.reload.bind(this));
        this.dialog.onShow(this._reloadWhenOutOfDate.bind(this));
        this.dialog.onConfirm(this._confirmDungeonRoutes.bind(this));

        for (let name in this.filters) {
            let value = this.filters[name].getValue();
            this._initialFilterValues[name] = Array.isArray(value) ? value.slice() : value;
        }
        $(this.options.clearFiltersSelector).on('click', this.clearFilters.bind(this));

        $(this.options.previousSelector).on('click', this._goToPage.bind(this, -1));
        $(this.options.nextSelector).on('click', this._goToPage.bind(this, 1));
        $(this.options.listSelector).on('change', '.route_picker_checkbox', this._onCheckboxChanged.bind(this));
        if (this.options.selectPageSelector) {
            $(this.options.selectPageSelector).on('change', this._onSelectPageChanged.bind(this));
        }

        this._refreshSelection();
    }

    /**
     * Opens the drawer; the first open loads the first page.
     * @param filters dungeonId puts the dungeon filter on this value first.
     */
    open(filters: {dungeonId?: number | string | null} = {}) {
        if (filters.dungeonId !== null && typeof filters.dungeonId !== 'undefined' &&
            this._setDungeonFilter(filters.dungeonId) && this.dialog.hasBeenShown()) {
            this.reload();
        }

        this.dialog.open();
    }

    close() {
        this.dialog.close();
    }

    /**
     * Registers a callback called with a CommonDungeonRoutePickerResult after every successful action.
     */
    onConfirmed(callback: CommonDungeonRoutePickerCallback) {
        this._onConfirmedCallbacks.push(callback);
    }

    /**
     * Replaces the routes already in the target, e.g. after the host undid an action or removed a route.
     * @param dungeonIds The dungeon of each of those routes, by public key.
     */
    setExistingPublicKeys(publicKeys: string[], dungeonIds: Record<string, number> | null = null) {
        this._existing = new Set(publicKeys);
        if (dungeonIds !== null) {
            this._existingDungeonIds = Object.assign({}, dungeonIds);
        }
        this._selected = this._selected.filter(publicKey => !this._existing.has(publicKey));

        this._refreshRows();
        this._refreshSelection();
    }

    getSelectedPublicKeys(): string[] {
        return this._selected.slice();
    }

    /**
     * Puts every filter back on the value the drawer started with and lists the first page for them.
     */
    clearFilters() {
        for (let name in this.filters) {
            let filter = this.filters[name];
            let value = this._initialFilterValues[name];
            let select = $<HTMLSelectElement>(filter.selector!)[0];

            if (typeof select !== 'undefined' && select.tomselect) {
                // Silent, so every filter's change handler does not load a page of its own - which also skips the
                // change event the "N selected" summary of a multi select repaints on
                select.tomselect.setValue(value, true);
                select.tomselect.selectpickerUpdateCountSummary?.();
            } else {
                filter.setValue(value);
            }
        }

        this.reload();
        $(this.options.titleSearchSelector).trigger('focus');
    }

    /**
     * @returns Whether any filter is off the value the drawer started with.
     */
    hasChangedFilters(): boolean {
        for (let name in this.filters) {
            if (JSON.stringify(this.filters[name].getValue()) !== JSON.stringify(this._initialFilterValues[name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Loads the first page again with the current filters.
     */
    reload() {
        this._page = 0;
        // The same filters may list other routes by now
        this._previousSearchParams = null;
        this._search();
    }

    /**
     * @returns How many more routes may be ticked, null when there is no limit.
     */
    getRemaining(): number | null {
        if (this.options.max === null || typeof this.options.max === 'undefined') {
            return null;
        }

        return Math.max(0, this.options.max - this._existing.size - this._selected.length);
    }

    /**
     * @returns How many more routes of the dungeon may be ticked, null when there is no limit.
     */
    getRemainingForDungeon(dungeonId: number): number | null {
        if (this.options.maxPerDungeon === null || typeof this.options.maxPerDungeon === 'undefined') {
            return null;
        }

        let self = this;
        let existingCount = [...this._existing].filter(publicKey => self._existingDungeonIds[publicKey] === dungeonId).length;
        let selectedCount = this._selected.filter(publicKey => self._dungeonRoutes[publicKey]?.dungeonId === dungeonId).length;

        return Math.max(0, this.options.maxPerDungeon - existingCount - selectedCount);
    }

    /**
     * @returns Whether the listed route's dungeon has no room left.
     * @private
     */
    _isDungeonFull(publicKey: string): boolean {
        let dungeonRoute = this._dungeonRoutes[publicKey];

        return typeof dungeonRoute !== 'undefined' && this.getRemainingForDungeon(dungeonRoute.dungeonId) === 0;
    }

    protected _syncsWithUrl(): boolean {
        return false;
    }

    /**
     * @returns Whether the filter changed.
     * @private
     */
    _setDungeonFilter(dungeonId: number | string): boolean {
        let select = $<HTMLSelectElement>(this.options.dungeonSelectSelector)[0];
        let value = String(dungeonId);

        if (typeof select === 'undefined' || select.value === value) {
            return false;
        }

        if (select.tomselect) {
            // Silent, so the change handler does not load a page of its own on top of ours
            select.tomselect.setValue(value, true);
        } else {
            this.filters.dungeon.setValue(value);
        }

        return select.value === value;
    }

    /**
     * A filter also reports when it merely lost focus; an unchanged search must not redraw the list under the user.
     * @private
     */
    _onFilterChanged() {
        if (!this.dialog.hasBeenShown() ||
            (!this._failed && this._previousFilterParams === this._getFilterParams())) {
            return;
        }

        this.reload();
    }

    /**
     * Opening the drawer again is the obvious way to try a list that failed to load once more; a list the
     * last action removed routes from is refetched for the same reason.
     * @private
     */
    _reloadWhenOutOfDate() {
        if (this._failed || this._listIsStale) {
            this.reload();
        }
    }

    /**
     * @private
     */
    _getFilterParams(): string {
        return JSON.stringify(new SearchParams(this.filters).params);
    }

    /**
     * @private
     */
    _goToPage(direction: number) {
        let lastPage = Math.max(0, Math.ceil(this._total / this.options.pageSize) - 1);
        this._page = Math.min(lastPage, Math.max(0, this._page + direction));
        this._search(true);
    }

    /**
     * @param keepRows Leaves the listed rows up until the answer arrives, so a page flip does not
     * move Previous/Next under the cursor; any other search empties the list first.
     */
    protected _search(keepRows: boolean = false) {
        let self = this;

        this._failed = false;
        this._listIsStale = false;
        this._previousFilterParams = this._getFilterParams();

        super._search({
            beforeSend: function () {
                if (!keepRows) {
                    self._renderRows([]);
                }
                self._setState('loading');
            },
            success: function (json: {recordsFiltered: number, data: PickerDungeonRouteRow[]}) {
                self._total = json.recordsFiltered;
                self._renderRows(json.data.map(row => new PickerDungeonRoute(row)));
                self._setState(json.data.length === 0 ? 'empty' : 'loaded');
            },
            error: function () {
                self._failed = true;
                self._total = 0;
                self._renderRows([]);
                self._setState('error');
            },
        }, {
            offset: this._page * this.options.pageSize,
            limit: this.options.pageSize,
        });
    }

    /**
     * @private
     */
    _setState(state: PickerState) {
        this._state = state;
        this._refreshSelectPage();

        $(this.options.loadingSelector).prop('hidden', state !== 'loading');
        $(this.options.emptySelector).prop('hidden', state !== 'empty');
        $(this.options.errorSelector).prop('hidden', state !== 'error');
        $(this.options.listSelector).closest('[aria-busy]').attr('aria-busy', state === 'loading' ? 'true' : 'false');

        let from = this._total === 0 ? 0 : this._page * this.options.pageSize + 1;
        let to = Math.min(this._total, (this._page + 1) * this.options.pageSize);
        $(this.options.rangeSelector).text(state === 'loaded' ? lang.get('js.dungeonroute_picker_range', {
            from: from,
            to: to,
            total: this._total,
        }) : '');

        $(this.options.clearFiltersSelector).prop('hidden', state !== 'empty' || !this.hasChangedFilters());

        let hasPrevious = state === 'loaded' && this._page > 0;
        let hasNext = state === 'loaded' && to < this._total;
        $(this.options.previousSelector).prop('disabled', !hasPrevious).attr('aria-disabled', hasPrevious ? 'false' : 'true');
        $(this.options.nextSelector).prop('disabled', !hasNext).attr('aria-disabled', hasNext ? 'false' : 'true');
    }

    /**
     * @private
     */
    _renderRows(dungeonRoutes: PickerDungeonRoute[]) {
        let self = this;
        let template = Handlebars.templates['dungeonroute_picker_row'];

        // A ticked route is kept after it leaves the listing: the host page is handed every route it adds,
        // and a selection may span pages and filters
        let kept: Record<string, PickerDungeonRoute> = {};
        this._selected.forEach(function (publicKey) {
            if (typeof self._dungeonRoutes[publicKey] !== 'undefined') {
                kept[publicKey] = self._dungeonRoutes[publicKey];
            }
        });
        this._dungeonRoutes = kept;

        $(this.options.listSelector).html(dungeonRoutes.map(function (dungeonRoute) {
            self._dungeonRoutes[dungeonRoute.publicKey] = dungeonRoute;

            return template($.extend({}, getHandlebarsDefaultVariables(),
                dungeonRoute.toTemplateData(self.options.fallbackImageBaseUrl, !!self.options.showTags)));
        }).join(''));

        this._refreshRows();
    }

    /**
     * The affix filter lists its affix icons, the same way the route table's filter does.
     * @private
     */
    _decorateAffixOptions() {
        let affixGroups = this.options.affixGroups || {};
        let template = Handlebars.templates['affixgroup_select_option_template'];

        for (let affixGroupId in affixGroups) {
            if (!affixGroups.hasOwnProperty(affixGroupId)) {
                continue;
            }

            $(`${this.options.affixSelectSelector} option[value='${affixGroupId}']`)
                .attr('data-content', template({affixes: affixGroups[affixGroupId]}));
        }

        refreshSelectPickers();
    }

    /**
     * Syncs every rendered row's checkbox with the existing and ticked routes and the max.
     * @private
     */
    _refreshRows() {
        let self = this;
        let isFull = this.getRemaining() === 0;

        $(this.options.listSelector).find('.route_picker_row').each(function () {
            let $row = $(this);
            let publicKey = $row.attr('data-public-key')!;
            let isExisting = self._existing.has(publicKey);
            let isSelected = self._selected.includes(publicKey);

            $row.toggleClass('route_picker_row_existing', isExisting);
            $row.toggleClass('route_picker_row_selected', isSelected);
            $row.find('.route_picker_already_in').prop('hidden', !isExisting);
            $row.find('.route_picker_checkbox')
                .prop('checked', isExisting || isSelected)
                .prop('disabled', isExisting || ((isFull || self._isDungeonFull(publicKey)) && !isSelected));
        });

        this._refreshSelectPage();
    }

    /**
     * @returns The listed page's routes that are not in the target yet, in listed order.
     * @private
     */
    _getPageSelectablePublicKeys(): string[] {
        let self = this;

        return $(this.options.listSelector).find('.route_picker_row').map(function () {
            return $(this).attr('data-public-key');
        }).get().filter(publicKey => !self._existing.has(publicKey));
    }

    /**
     * @returns Whether ticking the route now would be accepted.
     * @private
     */
    _canTick(publicKey: string): boolean {
        return !this._selected.includes(publicKey) && !this._existing.has(publicKey) && this.getRemaining() !== 0 &&
            !this._isDungeonFull(publicKey);
    }

    /**
     * Checked when every selectable route of the page is ticked, mixed when some are.
     * @private
     */
    _refreshSelectPage() {
        if (!this.options.selectPageSelector) {
            return;
        }

        let self = this;
        let selectable = this._getPageSelectablePublicKeys();
        let selectedCount = selectable.filter(publicKey => self._selected.includes(publicKey)).length;
        let canTickMore = selectable.some(publicKey => self._canTick(publicKey));
        let $checkbox = $(this.options.selectPageSelector);

        $checkbox.closest('.route_picker_select_page').prop('hidden', this._state !== 'loaded' || selectable.length === 0);
        $checkbox
            .prop('checked', selectable.length > 0 && selectedCount === selectable.length)
            .prop('indeterminate', selectedCount > 0 && selectedCount < selectable.length)
            .prop('disabled', selectedCount === 0 && !canTickMore);
    }

    /**
     * Ticks the page's routes in listed order while they fit; with nothing more to tick, a click unticks the page.
     * @private
     */
    _onSelectPageChanged() {
        let self = this;
        let selectable = this._getPageSelectablePublicKeys();

        if (selectable.some(publicKey => self._canTick(publicKey))) {
            selectable.forEach(function (publicKey) {
                if (self._canTick(publicKey)) {
                    self._selected.push(publicKey);
                }
            });
        } else {
            this._selected = this._selected.filter(publicKey => !selectable.includes(publicKey));
        }

        this._refreshRows();
        this._refreshSelection();

        let count = this._selected.length;
        let plural = count === 0 ? 'none' : (count === 1 ? 'one' : 'many');
        this.dialog.setStatus(lang.get(`js.dungeonroute_picker_selected_${plural}`, {count: count}));
    }

    /**
     * @private
     */
    _onCheckboxChanged(event: JQuery.TriggeredEvent) {
        let $checkbox = $(event.currentTarget);
        let publicKey = $checkbox.val() as string;

        if ($checkbox.prop('checked')) {
            if (this._canTick(publicKey)) {
                this._selected.push(publicKey);
            }
        } else {
            this._selected = this._selected.filter(selectedPublicKey => selectedPublicKey !== publicKey);
        }

        this._refreshRows();
        this._refreshSelection();
    }

    /**
     * @private
     */
    _refreshSelection() {
        let count = this._selected.length;
        let plural = count === 0 ? 'none' : (count === 1 ? 'one' : 'many');

        $(this.options.selectionSelector).text(lang.get(`js.dungeonroute_picker_selected_${plural}`, {count: count}));
        let isFull = this.getRemaining() === 0;
        let hasFullDungeon = !isFull && Object.keys(this._dungeonRoutes).some(publicKey =>
            !this._existing.has(publicKey) && !this._selected.includes(publicKey) && this._isDungeonFull(publicKey));

        $(this.options.fullSelector)
            .text(isFull
                ? lang.get(this._getFullKey(), {max: this.options.max!})
                : lang.get('js.dungeonroute_picker_dungeon_full', {max: this.options.maxPerDungeon!}))
            .prop('hidden', !isFull && !hasFullDungeon);
        this.dialog.setConfirmButton(
            lang.get(`js.${this.options.actionKeyPrefix}_${plural}`, {count: count}),
            count > 0 && !this._saving,
        );
    }

    /**
     * @returns The action's own wording of the max, or the drawer's general one when it has none.
     * @private
     */
    _getFullKey(): string {
        let actionKey = `js.${this.options.actionKeyPrefix}_full`;

        return lang.has(actionKey) ? actionKey : 'js.dungeonroute_picker_full';
    }

    /**
     * @private
     */
    _confirmDungeonRoutes() {
        let publicKeys = this.getSelectedPublicKeys();

        if (publicKeys.length === 0 || this._saving) {
            return;
        }

        if (!this.options.confirmsAction) {
            this._sendDungeonRoutes(publicKeys);

            return;
        }

        let plural = publicKeys.length === 1 ? 'one' : 'many';
        showConfirmYesCancel(
            lang.get(`js.${this.options.actionKeyPrefix}_confirm_${plural}`, {count: publicKeys.length}),
            this._sendDungeonRoutes.bind(this, publicKeys),
            null,
            {
                yesLabel: lang.get(`js.${this.options.actionKeyPrefix}_${plural}`, {count: publicKeys.length}),
                yesClass: 'btn btn-danger me-1',
                cancelClass: 'btn btn-secondary',
            }
        );
    }

    /**
     * @private
     */
    _sendDungeonRoutes(publicKeys: string[]) {
        let self = this;

        // Without an endpoint of its own the drawer only hands the routes over; the host page acts on them
        if (this.options.actionUrl === null || typeof this.options.actionUrl === 'undefined') {
            this._reportConfirmed(publicKeys, null);
            this.close();

            return;
        }

        this._saving = true;
        this._refreshSelection();

        let data: Record<string, string[]> = {};
        data[this.options.actionFieldName] = publicKeys;

        ajaxRequest({
            type: this.options.actionMethod,
            url: this.options.actionUrl,
            dataType: 'json',
            data: data,
            success: function (response) {
                let actedPublicKeys = self._getActedPublicKeys(publicKeys, response);

                if (actedPublicKeys.length > 0) {
                    self._reportConfirmed(actedPublicKeys, response);
                }

                // A server that acted on fewer routes than it was sent keeps the rest ticked, so the user
                // retries only those instead of a selection the endpoint would now reject
                if (actedPublicKeys.length < publicKeys.length) {
                    self.dialog.setStatus(lang.get(`js.${self.options.actionKeyPrefix}_failed`));

                    if (self._listIsStale) {
                        self.reload();
                    }

                    return;
                }

                self.close();
            },
            notifyError: false,
            error: function (xhr) {
                let gonePublicKeys = self._getGonePublicKeys(publicKeys, xhr);

                // An earlier request that committed but whose answer never arrived leaves its routes ticked;
                // the endpoint now rejects them as unknown, and they would block every retry of the rest
                if (gonePublicKeys.length > 0) {
                    self._reportConfirmed(gonePublicKeys, null);
                    self.dialog.setStatus(lang.get(`js.${self.options.actionKeyPrefix}_gone`, {count: gonePublicKeys.length}));
                    self.reload();

                    return;
                }

                self.dialog.setStatus(lang.get(`js.${self.options.actionKeyPrefix}_failed`));
            },
            complete: function () {
                self._saving = false;
                self._refreshSelection();
            },
        });
    }

    /**
     * The routes the server reports it acted on; every sent route when it reports nothing of its own.
     * @private
     */
    _getActedPublicKeys(publicKeys: string[], response: any): string[] {
        let field = this.options.actedFieldName;

        if (!field || response === null || typeof response !== 'object' || !Array.isArray(response[field])) {
            return publicKeys;
        }

        return publicKeys.filter(publicKey => response[field].includes(publicKey));
    }

    /**
     * The sent routes a validation error names as unknown, for an action that removes its routes.
     * @private
     */
    _getGonePublicKeys(publicKeys: string[], xhr: JQuery.jqXHR): string[] {
        let errors = xhr?.responseJSON?.errors;

        if (!this.options.removesActedRoutes || xhr?.status !== 422 || errors === null || typeof errors !== 'object') {
            return [];
        }

        let prefix = `${this.options.actionFieldName}.`;

        return publicKeys.filter((publicKey, index) => errors.hasOwnProperty(`${prefix}${index}`));
    }

    /**
     * @private
     */
    _reportConfirmed(publicKeys: string[], response: any) {
        let self = this;
        let dungeonRoutes = publicKeys
            .map(publicKey => self._dungeonRoutes[publicKey])
            .filter(dungeonRoute => typeof dungeonRoute !== 'undefined');

        if (this.options.removesActedRoutes) {
            // The routes are gone from the source, so they are not "already in the target" and must not keep
            // occupying the max either - the next batch starts with the whole allowance again
            publicKeys.forEach(publicKey => delete self._dungeonRoutes[publicKey]);
            this._listIsStale = true;
        } else {
            publicKeys.forEach(publicKey => self._existing.add(publicKey));
            dungeonRoutes.forEach(dungeonRoute => self._existingDungeonIds[dungeonRoute.publicKey] = dungeonRoute.dungeonId);
        }

        this._selected = this._selected.filter(publicKey => !publicKeys.includes(publicKey));
        this._refreshRows();
        this._refreshSelection();

        let result: CommonDungeonRoutePickerResult = {publicKeys: publicKeys, dungeonRoutes: dungeonRoutes, response: response};
        this.dialog.trigger('dungeonroutepicker:confirmed', [result]);
        this._onConfirmedCallbacks.forEach(callback => callback(result));
    }
}
