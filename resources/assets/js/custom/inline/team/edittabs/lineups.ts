import {InlineCode} from '../../inlinecode.ts';
import {defaultAjaxErrorFn, showConfirmYesCancel, showErrorNotification, showSuccessNotification} from '../../layouts/app.ts';
import {type Lineup, type LineupClass, LineupDialog, type LineupMember, type LineupRoutesSource} from './lineupdialog.ts';
import type {TeamEditTabsOverview} from './overview.ts';

export interface TeamEditTabsLineupsOptions {
    lineupUrl: string;
    overviewInlineId: string;
    settingsTabSelector: string;
    rootSelector: string;
    contentSelector: string;
    statusSelector: string;
    /** Every button on the page that creates a lineup. */
    newSelector: string;
    settingsNewSelector: string;
    overviewSelector: string;
    dialogSelector: string;
    classes: LineupClass[];
}

/**
 * The lineups in the settings of a team. The server renders the list, which is fetched again after every change and
 * before a lineup is changed or deleted, so that nobody works from what somebody else has changed since.
 */
export class TeamEditTabsLineups extends InlineCode {
    declare options: TeamEditTabsLineupsOptions;
    declare _dialog: LineupDialog;
    declare _opener: HTMLElement | null;
    declare _isOpenedFromOverview: boolean;
    declare _isOrdering: boolean;
    declare _isOrderChanged: boolean;
    declare _moveCount: number;
    /** Of the buttons that open something: only the last one clicked still does so once the list is there. */
    declare _clickCount: number;

    constructor(id: string, bladePath: string, options: TeamEditTabsLineupsOptions) {
        super(id, bladePath, options);

        this._dialog = new LineupDialog({
            dialogSelector: options.dialogSelector,
            lineupUrl: options.lineupUrl,
            classes: options.classes,
            onSaved: (lineup, isNew) => this._onSaved(lineup, isNew),
            onOutdated: () => this.reload(),
            onHidden: () => this._focus(this._opener?.id ?? ''),
        });
        this._opener = null;
        this._isOpenedFromOverview = false;
        this._isOrdering = false;
        this._isOrderChanged = false;
        this._moveCount = 0;
        this._clickCount = 0;
    }

    activate() {
        super.activate();

        this._dialog.activate();

        // The overview replaces its own button with every choice made there
        $(document).on('click', this.options.newSelector, clickEvent => this._openNew(clickEvent.currentTarget as HTMLElement));
        $(this.options.rootSelector)
            .on('click', '.team_lineups_edit', clickEvent => this._withFreshLineup(clickEvent.currentTarget, (lineup, item) =>
                this._openDialog(item.querySelector<HTMLElement>('.team_lineups_edit')!, lineup)))
            .on('click', '.team_lineups_delete', clickEvent => this._withFreshLineup(clickEvent.currentTarget, (lineup, item) =>
                this._confirmDelete(lineup, parseInt(item.dataset.assignedRoutes!))))
            .on('click', '.team_lineups_move', clickEvent => this._move(clickEvent.currentTarget));

        // Routes can have been assigned for a lineup on the overview
        $(this.options.settingsTabSelector).on('shown.bs.tab', () => this.reload());
    }

    reload(onShown: () => void = () => {}) {
        let moveCount = this._moveCount;

        $.ajax({
            type: 'GET',
            url: this.options.lineupUrl,
            dataType: 'html',
            success: html => {
                let $content = $('<div>').append($.parseHTML(html)).find(this.options.contentSelector);
                if ($content.length === 0) {
                    // Somebody whose session ended gets the login page
                    location.reload();
                    return;
                }

                // This list is from before a move that is still being saved, or that has been saved since
                if (!this._isOrdering) {
                    if (moveCount !== this._moveCount) {
                        this.reload(onShown);
                        return;
                    }
                    this._show($content);
                }
                onShown();
            },
            error: defaultAjaxErrorFn,
        });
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
    }

    /**
     * The button may be gone, together with its lineup.
     * @private
     */
    _focus(id: string) {
        let element = document.getElementById(id) ?? document.querySelector<HTMLElement>(this.options.settingsNewSelector);
        element?.focus({preventScroll: true});
    }

    /**
     * Routes assigned since the page was opened can be copied as well.
     * @private
     */
    _openNew(opener: HTMLElement) {
        let isOpenedFromOverview = opener.closest(this.options.overviewSelector) !== null;
        let clickCount = ++this._clickCount;

        this.reload(() => {
            if (clickCount === this._clickCount) {
                this._openDialog(opener, null, isOpenedFromOverview);
            }
        });
    }

    /**
     * @private
     */
    _openDialog(opener: HTMLElement, lineup: Lineup | null, isOpenedFromOverview: boolean = false) {
        this._clickCount++;
        this._opener = opener;
        this._isOpenedFromOverview = isOpenedFromOverview;

        let members = $(this.options.rootSelector).find(this.options.contentSelector).attr('data-members')!;
        this._dialog.open(lineup, JSON.parse(members) as LineupMember[], this._getRoutesSources());
    }

    /**
     * @private
     */
    _getRoutesSources(): LineupRoutesSource[] {
        return this._getItems()
            .map(item => {
                let {id, name} = this._getLineup(item);

                return {id, name, routeCount: parseInt(item.dataset.copyableRoutes!)};
            })
            .filter(source => source.routeCount > 0);
    }

    /**
     * @private
     */
    _withFreshLineup(button: HTMLElement, callback: (lineup: Lineup, item: HTMLElement) => void) {
        let lineupId = this._getLineup(this._getItem(button)).id;
        let clickCount = ++this._clickCount;

        this.reload(() => {
            if (clickCount !== this._clickCount) {
                return;
            }

            let item = this._getItems().find(candidate => this._getLineup(candidate).id === lineupId);
            if (item === undefined) {
                showErrorNotification(lang.get('js.team_lineup_gone'));
                return;
            }

            callback(this._getLineup(item), item);
        });
    }

    /**
     * @private
     */
    _onSaved(lineup: Lineup, isNew: boolean) {
        this.reload();

        // The overview fetches its content again by itself when its tab is opened
        if (isNew && this._isOpenedFromOverview) {
            (_inlineManager.getInlineCodeById(this.options.overviewInlineId) as TeamEditTabsOverview).showLineup(lineup.id);
        }
    }

    /**
     * @private
     */
    _confirmDelete(lineup: Lineup, assignedRouteCount: number) {
        let routes = assignedRouteCount === 0 ? 'none' : (assignedRouteCount === 1 ? 'one' : 'many');
        let texts = [
            lang.get('js.team_lineup_delete_confirm', {name: Handlebars.escapeExpression(lineup.name)}),
            lang.get(`js.team_lineup_delete_routes_${routes}`, {count: assignedRouteCount}),
        ];

        showConfirmYesCancel(texts.join('<br><br>'), () => this._delete(lineup), () => this._focus(`team_lineup_delete_${lineup.id}`), {
            yesLabel: lang.get('js.team_lineup_delete_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
            // The page behind the question keeps the focus otherwise
            callbacks: {
                onShow: function (this: unknown) {
                    (this as {barDom: HTMLElement}).barDom.querySelector<HTMLElement>('button:last-of-type')?.focus();
                },
            },
        });
    }

    /**
     * @private
     */
    _delete(lineup: Lineup) {
        $.ajax({
            type: 'POST',
            url: `${this.options.lineupUrl}/${lineup.id}`,
            dataType: 'json',
            data: {_method: 'DELETE'},
            success: () => {
                showSuccessNotification(lang.get('js.team_lineup_deleted'));
                this.reload(() => this._focus(''));
            },
            error: (xhr: JQuery.jqXHR, textStatus: string, errorThrown: string) => {
                if (xhr.status === 404) {
                    showErrorNotification(lang.get('js.team_lineup_gone'));
                    this.reload();
                    return;
                }

                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
            },
        });
    }

    /**
     * @private
     */
    _move(button: HTMLElement) {
        // Disabling the button for real would drop the focus of whoever moves a lineup all the way with the keyboard
        if (button.getAttribute('aria-disabled') === 'true') {
            return;
        }

        let item = this._getItem(button);
        if (button.dataset.direction === 'up') {
            item.previousElementSibling!.before(item);
        } else {
            item.nextElementSibling!.after(item);
        }
        button.focus({preventScroll: true});

        let items = this._getItems();
        items.forEach((candidate, index) => {
            candidate.querySelector('[data-direction="up"]')!.setAttribute('aria-disabled', `${index === 0}`);
            candidate.querySelector('[data-direction="down"]')!.setAttribute('aria-disabled', `${index === items.length - 1}`);
        });
        $(this.options.statusSelector).text(lang.get('js.team_lineup_moved', {
            name: this._getLineup(item).name,
            position: items.indexOf(item) + 1,
            count: items.length,
        }));

        this._saveOrder();
    }

    /**
     * One request at a time: two moves right after each other could arrive in the wrong order.
     * @private
     */
    _saveOrder() {
        this._moveCount++;
        this._isOrderChanged = true;
        if (this._isOrdering) {
            return;
        }
        this._isOrdering = true;
        this._isOrderChanged = false;

        let isFailed = false;
        $.ajax({
            type: 'POST',
            url: `${this.options.lineupUrl}/order`,
            dataType: 'json',
            data: {_method: 'PUT', lineups: this._getItems().map(item => this._getLineup(item).id)},
            error: (xhr: JQuery.jqXHR, textStatus: string, errorThrown: string) => {
                isFailed = true;
                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
            },
            complete: () => {
                this._isOrdering = false;
                if (isFailed) {
                    this.reload();
                } else if (this._isOrderChanged) {
                    this._saveOrder();
                }
            },
        });
    }

    /**
     * @private
     */
    _getItems(): HTMLElement[] {
        return $(this.options.rootSelector).find('[data-lineup]').toArray();
    }

    /**
     * @private
     */
    _getItem(button: HTMLElement): HTMLElement {
        return button.closest<HTMLElement>('[data-lineup]')!;
    }

    /**
     * @private
     */
    _getLineup(item: HTMLElement): Lineup {
        return JSON.parse(item.dataset.lineup!) as Lineup;
    }
}
