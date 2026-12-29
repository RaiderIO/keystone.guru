import {ThumbnailRefresh} from '../../dungeonroute/discover/thumbnailrefresh.ts';
import {InlineCode} from '../../inlinecode.ts';
import {defaultAjaxErrorFn, guardedAjaxClick, refreshTooltips, showErrorNotification, showSuccessNotification} from '../../layouts/app.ts';
import type {AssignedRouteContext} from './assignedroutechanges.ts';
import {AssignedRouteDialog, type AssignedRouteDialogCallbacks} from './assignedroutedialog.ts';

export interface TeamEditTabsOverviewOptions {
    overviewUrl: string;
    assignedRouteUrl: string;
    tabSelector: string;
    rootSelector: string;
    statusSelector: string;
    contentSelector: string;
    choiceSelector: string;
    levelsSelector: string;
    answerSelector: string;
    answerHeadingSelector: string;
    addRoutesSelector: string;
    headerAddRoutesSelector: string;
    assignSelector: string;
    continueSelector: string;
    dialogSelector: string;
}

type AssignedRouteLoss = {
    original_enemy_count: number;
    enemy_count: number;
    original_enemy_forces_percentage: number;
    enemy_forces_percentage: number;
    edit_url: string;
};

/**
 * The lineup, dungeon and key level are links to this page with that choice in the address. The server renders the
 * answer, here only the content of the tab is replaced instead of the whole page.
 */
export class TeamEditTabsOverview extends InlineCode {
    declare options: TeamEditTabsOverviewOptions;
    declare _dialog: AssignedRouteDialog;
    declare _thumbnailRefresh: ThumbnailRefresh;
    declare _request: JQuery.jqXHR | null;
    declare _shownSearch: string;
    declare _dialogCallbacks: AssignedRouteDialogCallbacks;
    declare _continuedIds: Set<string>;

    constructor(id: string, bladePath: string, options: TeamEditTabsOverviewOptions) {
        super(id, bladePath, options);

        this._dialog = new AssignedRouteDialog({
            dialogSelector: options.dialogSelector,
            assignedRouteUrl: options.assignedRouteUrl,
            onChanged: () => this._dialogCallbacks.onChanged(),
            onHidden: () => this._dialogCallbacks.onHidden(),
        });
        this._dialogCallbacks = {onChanged: () => {}, onHidden: () => {}};
        this._thumbnailRefresh = new ThumbnailRefresh();
        this._continuedIds = new Set();
        this._request = null;
        this._shownSearch = '';
    }

    activate() {
        super.activate();

        this._dialog.activate();

        $(this.options.rootSelector)
            .on('click', this.options.choiceSelector, clickEvent => this._onChoiceClicked(clickEvent))
            .on('click', this.options.addRoutesSelector, () => {
                $(this.options.headerAddRoutesSelector).trigger('click');
            })
            .on('click', this.options.assignSelector, clickEvent => this._openDialog(clickEvent.currentTarget as HTMLElement))
            .on('click', this.options.continueSelector, clickEvent => this.continueAssignedRoute(clickEvent.currentTarget as HTMLElement, () => this.reload()));

        window.addEventListener('popstate', () => this._onPopState());
        // Routes can have been added, removed or published on the other tabs, the run sheet can have put another lineup in
        // the address, and going back in the history shows the tab for an earlier choice
        $(this.options.tabSelector).on('shown.bs.tab', () => this._loadAddress());

        this._onContentShown();
        this._replaceAddress();
        this._showLevel('center');
    }

    /**
     * Shows the current choice again, with what changed on the server since. A hidden overview does that once its tab is
     * shown.
     */
    reload() {
        if (!this._isShown()) {
            return;
        }

        this._load(this._shownSearch, () => this._replaceAddress());
    }

    /**
     * Shows the same dungeon and key level for this lineup.
     */
    showLineup(lineupId: number) {
        let search = new URLSearchParams(this._shownSearch);
        search.set('lineup', `${lineupId}`);

        this._load(`?${search}`, () => history.pushState(null, '', location.pathname + this._shownSearch));
    }

    /**
     * @private
     */
    _onChoiceClicked(clickEvent: JQuery.TriggeredEvent) {
        // Leave opening a link in another tab or window to the browser
        if (clickEvent.ctrlKey || clickEvent.metaKey || clickEvent.shiftKey || clickEvent.altKey) {
            return;
        }
        clickEvent.preventDefault();

        let choice = clickEvent.currentTarget as HTMLAnchorElement;
        let search = new URL(choice.href).search;
        if (search === this._shownSearch) {
            this._request?.abort();
            return;
        }

        this._load(search, () => {
            history.pushState(null, '', location.pathname + this._shownSearch);
            this._scrollToAnswer();
        }, choice);
    }

    /**
     * @private
     */
    _onPopState() {
        // Also fires for a link to an element on this page
        if (location.search === this._shownSearch) {
            this._request?.abort();
            return;
        }

        let tabs = Array.from(document.querySelectorAll<HTMLElement>('[data-bs-toggle="tab"]'));
        let overviewTab = document.querySelector<HTMLElement>(this.options.tabSelector)!;
        let tab = tabs.find(tab => tab.getAttribute('href') === location.hash) ?? overviewTab;
        if (tab === overviewTab && this._isShown()) {
            this._loadAddress();
        } else {
            // The overview loads the address once its tab is shown
            bootstrap.Tab.getOrCreateInstance(tab).show();
        }
    }

    /**
     * @private
     */
    _isShown(): boolean {
        return document.querySelector(this.options.tabSelector)!.classList.contains('active');
    }

    /**
     * @private
     */
    _loadAddress() {
        this._load(location.search, () => this._replaceAddress());
    }

    /**
     * @param choice The link to mark as chosen while its answer is on its way
     * @private
     */
    _load(search: string, onShown: () => void, choice: HTMLAnchorElement | null = null) {
        this._request?.abort();

        let $root = $(this.options.rootSelector);
        let previousChoice = choice?.closest('ul')?.querySelector('[aria-current]') ?? null;
        let markChoice = (chosen: Element | null, other: Element | null) => {
            other?.removeAttribute('aria-current');
            chosen?.setAttribute('aria-current', 'true');
        };
        if (choice !== null) {
            markChoice(choice, previousChoice);
        }
        $root.attr('aria-busy', 'true');

        let request = $.ajax({
            type: 'GET',
            url: this.options.overviewUrl + search,
            dataType: 'html',
            success: html => {
                let $content = $('<div>').append($.parseHTML(html)).find(this.options.contentSelector);
                if ($content.length === 0) {
                    // Somebody whose session ended gets the login page
                    location.reload();
                    return;
                }

                this._show($content);
                // The address is of the tab that is shown now
                if (this._isShown()) {
                    onShown();
                }
            },
            error: (xhr: JQuery.jqXHR, textStatus: string, errorThrown: string) => {
                if (choice !== null) {
                    markChoice(previousChoice, choice);
                }
                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
            },
            complete: () => {
                // An aborted request has a newer one in its place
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
        let scrollLeft = $root.find(this.options.levelsSelector).scrollLeft() ?? 0;
        let focused = document.activeElement;
        let focusedId = focused !== null && $root[0]?.contains(focused) ? focused.id : '';

        $root.empty().append($content);
        $root.find(this.options.levelsSelector).scrollLeft(scrollLeft);
        this._showLevel('nearest');
        if (focusedId !== '') {
            this._focus(focusedId);
        }

        this._onContentShown();
        $(this.options.statusSelector).text($(this.options.answerHeadingSelector).toArray()
            .map(heading => (heading.textContent ?? '').trim().replace(/\s+/g, ' '))
            .join(': '));
    }

    /**
     * The new content may lack the element, such as the button of an assigned route that does not exist any more.
     * @private
     */
    _focus(id: string) {
        let element = document.getElementById(id) ?? document.querySelector<HTMLElement>(this.options.answerSelector);
        element?.focus({preventScroll: true});
    }

    /**
     * @private
     */
    _onContentShown() {
        let url = $(this.options.rootSelector).find(this.options.contentSelector).attr('data-url');
        this._shownSearch = url === undefined ? location.search : new URL(url, location.href).search;

        this._thumbnailRefresh.refreshHandlers();
        refreshTooltips();
    }

    /**
     * Puts what is shown in the address, so that it can be shared: it may come from what this page remembers, or be the
     * nearest thing to an outdated link.
     * @private
     */
    _replaceAddress() {
        history.replaceState(history.state, '', location.pathname + this._shownSearch + location.hash);
    }

    /**
     * On a phone the answer starts below the choices, partly off the screen. Scrolls no further than it takes to show it.
     * @private
     */
    _scrollToAnswer() {
        document.querySelector(this.options.answerSelector)?.scrollIntoView({
            block: 'nearest',
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });
    }

    /**
     * On a phone the levels are a strip that scrolls sideways.
     * @private
     */
    _showLevel(position: 'center' | 'nearest') {
        let levels = document.querySelector<HTMLElement>(`${this.options.rootSelector} ${this.options.levelsSelector}`);
        let level = levels?.querySelector<HTMLElement>('[aria-current]') ?? null;
        if (levels === null || level === null) {
            return;
        }

        let start = level.getBoundingClientRect().left - levels.getBoundingClientRect().left + levels.scrollLeft;
        let end = start + level.offsetWidth;
        if (position === 'center') {
            levels.scrollLeft = (start + end - levels.clientWidth) / 2;
        } else if (start < levels.scrollLeft) {
            levels.scrollLeft = start;
        } else if (end > levels.scrollLeft + levels.clientWidth) {
            levels.scrollLeft = end - levels.clientWidth;
        }
    }

    /**
     * @private
     */
    _openDialog(button: HTMLElement) {
        let context = $(this.options.rootSelector).find(this.options.contentSelector).attr('data-context');

        this.openAssignedRouteDialog(button, context!, {
            onChanged: () => this.reload(),
            onHidden: () => this._focus(button.id),
        });
    }

    /**
     * Brings an assigned route from an earlier season into this one, for the buttons of
     * team/overview/continuation.blade.php on any tab.
     * @param onChanged Called when what the page shows is out of date
     */
    continueAssignedRoute(button: HTMLElement, onChanged: () => void) {
        let assignedRouteId = button.dataset.assignedRouteId!;
        if (this._continuedIds.has(assignedRouteId)) {
            return;
        }
        this._continuedIds.add(assignedRouteId);

        // The answer, the list below it and the run sheet each have a button for the same assigned route
        guardedAjaxClick($(`${this.options.continueSelector}[data-assigned-route-id="${assignedRouteId}"]`), {
            type: 'POST',
            url: `${this.options.assignedRouteUrl}/${assignedRouteId}/continue`,
            dataType: 'json',
            success: ({data}: {data: {loss: AssignedRouteLoss | null}}) => this._showContinued(data.loss),
            error: (xhr: JQuery.jqXHR, textStatus: string, errorThrown: string) => {
                this._continuedIds.delete(assignedRouteId);
                if (xhr.status === 404) {
                    showErrorNotification(lang.get('js.team_assign_gone'));
                } else if (typeof xhr.responseJSON?.edit_url === 'string') {
                    // The copy is there but cannot be published yet. Stays until it is closed: there is something to do
                    showErrorNotification(
                        `${$('<div>').text(xhr.responseJSON.message).html()} ${this._getCopyLink(xhr.responseJSON.edit_url)}`,
                        {timeout: false},
                    );
                } else {
                    defaultAjaxErrorFn(xhr, textStatus, errorThrown);
                }
            },
            complete: () => {
                // The browser drops the focus of a button that is disabled, and the new content takes over where it is
                button.focus({preventScroll: true});
                // Also after a refusal: somebody else was first, or the copy is there but not complete
                onChanged();
            },
        });
    }

    /**
     * @param loss What the copy does less than the route it was made from
     * @private
     */
    _showContinued(loss: AssignedRouteLoss | null) {
        if (loss === null) {
            showSuccessNotification(lang.get('js.team_assign_continued'));

            return;
        }

        let lossText = lang.get('js.team_assign_continued_with_loss', {
            enemies: loss.enemy_count,
            originalEnemies: loss.original_enemy_count,
            forces: loss.enemy_forces_percentage,
            originalForces: loss.original_enemy_forces_percentage,
        });
        // Stays until it is closed: there is something to do
        showSuccessNotification(`${lang.get('js.team_assign_continued')} ${lossText} ${this._getCopyLink(loss.edit_url)}`, {timeout: false});
    }

    /**
     * @private
     */
    _getCopyLink(url: string): string {
        // The colour of a link is hard to read on a notification
        return $('<a class="text-reset text-decoration-underline">').attr('href', url).text(lang.get('js.team_assign_open_copy')).prop('outerHTML');
    }

    /**
     * The page has one dialog, for the buttons of team/overview/rowfooter.blade.php on any tab.
     * @param context As JSON, of the dungeon the button's route is for
     */
    openAssignedRouteDialog(button: HTMLElement, context: string, callbacks: AssignedRouteDialogCallbacks) {
        let assignedRouteId = button.dataset.assignedRouteId;

        this._dialogCallbacks = callbacks;
        this._dialog.open({
            publicKey: button.dataset.publicKey!,
            title: button.dataset.title!,
            levels: {min: parseInt(button.dataset.levelMin!), max: parseInt(button.dataset.levelMax!)},
            assignedRouteId: assignedRouteId === undefined ? null : parseInt(assignedRouteId),
        }, (JSON.parse(context) as AssignedRouteContext));
    }
}
