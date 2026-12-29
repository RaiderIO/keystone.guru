import {ThumbnailRefresh} from '../../dungeonroute/discover/thumbnailrefresh.ts';
import {InlineCode} from '../../inlinecode.ts';
import {defaultAjaxErrorFn, refreshTooltips} from '../../layouts/app.ts';
import type {KeyLevels} from './assignedroutechanges.ts';
import type {TeamEditTabsOverview} from './overview.ts';

export interface TeamEditTabsRunSheetOptions {
    runSheetUrl: string;
    overviewInlineId: string;
    tabSelector: string;
    rootSelector: string;
    contentSelector: string;
    lineupSelector: string;
    rowSelector: string;
    gapSelector: string;
    toggleSelector: string;
    routesSelector: string;
    routesHeadingSelector: string;
    addRoutesSelector: string;
    headerAddRoutesSelector: string;
    assignSelector: string;
    continueSelector: string;
}

/** The row whose routes are shown. */
export interface RunSheetOpenRow {
    dungeon: string;
    /** The gap a moderator is filling, null when the row was just opened. */
    levels: KeyLevels | null;
}

/**
 * The run sheet on the Routes tab. The server renders it for the lineup in the address, with the routes of at most one
 * dungeon in it.
 */
export class TeamEditTabsRunSheet extends InlineCode {
    declare options: TeamEditTabsRunSheetOptions;
    declare _thumbnailRefresh: ThumbnailRefresh;
    declare _request: JQuery.jqXHR | null;
    declare _openRow: RunSheetOpenRow | null;

    constructor(id: string, bladePath: string, options: TeamEditTabsRunSheetOptions) {
        super(id, bladePath, options);

        this._thumbnailRefresh = new ThumbnailRefresh();
        this._request = null;
        this._openRow = null;
    }

    activate() {
        super.activate();

        $(this.options.rootSelector)
            .on('click', this.options.lineupSelector, clickEvent => this._onLineupClicked(clickEvent))
            .on('click', this.options.toggleSelector, clickEvent => this._onToggleClicked(clickEvent.currentTarget as HTMLElement))
            .on('click', this.options.gapSelector, clickEvent => this._onGapClicked(clickEvent.currentTarget as HTMLElement))
            .on('click', this.options.addRoutesSelector, () => {
                $(this.options.headerAddRoutesSelector).trigger('click');
            })
            .on('click', this.options.assignSelector, clickEvent => this._openDialog(clickEvent.currentTarget as HTMLElement))
            .on('click', this.options.continueSelector, clickEvent => this._getOverview()
                .continueAssignedRoute(clickEvent.currentTarget as HTMLElement, () => this.reload()));

        window.addEventListener('popstate', () => this._reloadIfVisible());
        // The lineup or the assigned routes can have changed on the overview
        $(this.options.tabSelector).on('shown.bs.tab', () => this.reload());
    }

    /**
     * Shows the same row again, with what changed on the server since.
     */
    reload() {
        this._load(location.search, this._openRow);
    }

    /**
     * @private
     */
    _reloadIfVisible() {
        if (document.querySelector(this.options.tabSelector)?.classList.contains('active')) {
            this.reload();
        }
    }

    /**
     * @private
     */
    _onLineupClicked(clickEvent: JQuery.TriggeredEvent) {
        // Leave opening a link in another tab or window to the browser
        if (clickEvent.ctrlKey || clickEvent.metaKey || clickEvent.shiftKey || clickEvent.altKey) {
            return;
        }
        clickEvent.preventDefault();

        // The dungeon and key level in the address are the overview's
        let search = new URLSearchParams(location.search);
        search.set('lineup', (clickEvent.currentTarget as HTMLElement).dataset.lineup!);

        this._load(`?${search}`, this._openRow, () => {
            if (location.search !== `?${search}`) {
                history.pushState(null, '', `${location.pathname}?${search}${location.hash}`);
            }
        });
    }

    /**
     * @private
     */
    _onToggleClicked(toggle: HTMLElement) {
        if (toggle.getAttribute('aria-expanded') === 'true') {
            this._request?.abort();
            this._openRow = null;
            toggle.setAttribute('aria-expanded', 'false');
            $(this._getRow(toggle)).find(this.options.routesSelector).prop('hidden', true).empty();
            return;
        }

        this._load(location.search, {dungeon: this._getRow(toggle).dataset.dungeon!, levels: null});
    }

    /**
     * @private
     */
    _onGapClicked(gap: HTMLElement) {
        this._load(location.search, {
            dungeon: this._getRow(gap).dataset.dungeon!,
            levels: {min: parseInt(gap.dataset.levelMin!), max: parseInt(gap.dataset.levelMax!)},
        }, () => {
            document.querySelector<HTMLElement>(`${this.options.rootSelector} ${this.options.routesHeadingSelector}`)?.focus();
        });
    }

    /**
     * @private
     */
    _load(search: string, openRow: RunSheetOpenRow | null, onShown: () => void = () => {}) {
        this._request?.abort();

        let parameters = new URLSearchParams(search);
        if (openRow !== null) {
            parameters.set('open', openRow.dungeon);
            if (openRow.levels !== null) {
                parameters.set('open_min', `${openRow.levels.min}`);
                parameters.set('open_max', `${openRow.levels.max}`);
            }
        }

        let $root = $(this.options.rootSelector);
        $root.attr('aria-busy', 'true');

        let request = $.ajax({
            type: 'GET',
            url: `${this.options.runSheetUrl}?${parameters}`,
            dataType: 'html',
            success: html => {
                let $content = $('<div>').append($.parseHTML(html)).find(this.options.contentSelector);
                if ($content.length === 0) {
                    // Somebody whose session ended gets the login page
                    location.reload();
                    return;
                }

                this._openRow = openRow;
                this._show($content);
                onShown();
            },
            error: defaultAjaxErrorFn,
            complete: () => {
                // An aborted request has a newer one in its place, or nothing left to wait for
                if (this._request === request) {
                    this._request = null;
                    $root.attr('aria-busy', 'false');
                }
            },
        });
        this._request = request;
    }

    /**
     * @private
     */
    _show($content: JQuery) {
        let $root = $(this.options.rootSelector);
        let focused = document.activeElement;
        let focusedId = focused !== null && $root[0]?.contains(focused) ? focused.id : '';

        $root.empty().append($content);
        if (focusedId !== '') {
            this._focus(focusedId);
        }

        this._thumbnailRefresh.refreshHandlers();
        refreshTooltips();
    }

    /**
     * The new content may lack the element, such as the gap that was just filled.
     * @private
     */
    _focus(id: string) {
        let element = document.getElementById(id) ??
            document.querySelector<HTMLElement>(`${this.options.rootSelector} ${this.options.toggleSelector}[aria-expanded="true"]`);
        element?.focus({preventScroll: true});
    }

    /**
     * @private
     */
    _openDialog(button: HTMLElement) {
        this._getOverview().openAssignedRouteDialog(button, $(this.options.rootSelector).find(this.options.contentSelector).attr('data-context')!, {
            onChanged: () => {
                if (this._openRow !== null) {
                    // The gap is filled, or a part of it
                    this._openRow = {...this._openRow, levels: null};
                }
                this.reload();
            },
            onHidden: () => this._focus(button.id),
        });
    }

    /**
     * @private
     */
    _getOverview(): TeamEditTabsOverview {
        return _inlineManager.getInlineCodeById(this.options.overviewInlineId) as TeamEditTabsOverview;
    }

    /**
     * @private
     */
    _getRow(element: HTMLElement): HTMLElement {
        return element.closest<HTMLElement>(this.options.rowSelector)!;
    }
}
