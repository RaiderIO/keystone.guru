import {guardedAjaxClick, showSuccessNotification} from '../../layouts/app.ts';
import {
    type AgreedRoute,
    type AgreedRouteContext,
    type AgreedRouteProposal,
    describeAgreedRouteChanges,
    type KeyLevels,
} from './agreedroutechanges.ts';

export interface AgreedRouteDialogCallbacks {
    /** Called when what the page shows is out of date. */
    onChanged: () => void;
    /** Called when the dialog is gone, to put the focus back on the page. */
    onHidden: () => void;
}

export interface AgreedRouteDialogOptions extends AgreedRouteDialogCallbacks {
    dialogSelector: string;
    agreedRouteUrl: string;
}

/** The route the dialog is opened for. */
export interface AgreedRouteTarget {
    publicKey: string;
    title: string;
    levels: KeyLevels;
    /** Null to agree on the route for more levels, else the agreed route to change. */
    agreedRouteId: number | null;
}

/**
 * Agrees on a route for a range of key levels, or changes or removes such an agreement. The markup is
 * team/overview/agreemodal.blade.php.
 */
export class AgreedRouteDialog {
    declare _options: AgreedRouteDialogOptions;
    declare _context: AgreedRouteContext | null;
    declare _target: AgreedRouteTarget | null;
    declare _agreedRoute: AgreedRoute | null;

    constructor(options: AgreedRouteDialogOptions) {
        this._options = options;
        this._context = null;
        this._target = null;
        this._agreedRoute = null;
    }

    activate() {
        this._find('form').on('submit', submitEvent => {
            submitEvent.preventDefault();
            this._save();
        });
        this._find('[name="level_min"]').on('change', () => this._onLevelChanged('level_min'));
        this._find('[name="level_max"]').on('change', () => this._onLevelChanged('level_max'));
        this._find('[name="team_agree_scope"]').on('change', () => this._refreshChanges());
        this._find('.team_agree_remove').on('click', () => this._remove());
        this._find('.team_agree_reload').on('click', () => this._close());
        $(this._options.dialogSelector).on('hidden.bs.modal', () => this._options.onHidden());
    }

    open(target: AgreedRouteTarget, context: AgreedRouteContext) {
        this._target = target;
        this._context = context;
        this._agreedRoute = context.agreedRoutes.find(agreedRoute => agreedRoute.id === target.agreedRouteId) ?? null;

        let isChange = this._agreedRoute !== null;
        this._find('#team_agree_modal_title').text(lang.get(isChange ? 'js.team_agree_title_change' : 'js.team_agree_title'));
        this._find('.team_agree_route').text(target.title);
        this._find('.team_agree_save').text(lang.get(isChange ? 'js.team_agree_save_change' : 'js.team_agree_save'));
        this._find('.team_agree_remove').prop('hidden', !isChange);

        this._find('.team_agree_scope').prop('hidden', context.lineup === null);
        this._find('.team_agree_lineup_name').text(context.lineup?.name ?? '');
        // What a team agrees on with a single lineup also has to count for the lineups it makes later
        let isForTeam = this._agreedRoute === null ?
            context.lineup === null || !context.hasLineupChoice :
            this._agreedRoute.lineupId === null;
        this._find('#team_agree_scope_team').prop('checked', isForTeam);
        this._find('#team_agree_scope_lineup').prop('checked', !isForTeam);

        this._setLevel('level_min', target.levels.min);
        this._setLevel('level_max', target.levels.max);

        this._showError(null);
        this._refreshChanges();
        this._getModal().show();
    }

    /**
     * An agreed route can be for levels that are not in the season, those have no option.
     * @private
     */
    _setLevel(name: 'level_min' | 'level_max', level: number) {
        let $level = this._find(`[name="${name}"]`);
        let options = $level.find('option').toArray().map(option => parseInt((option as HTMLOptionElement).value));

        $level.val(Math.min(Math.max(level, options[0]), options[options.length - 1]));
    }

    /**
     * Moves the other end along, so that the lowest level is never above the highest.
     * @private
     */
    _onLevelChanged(changed: 'level_min' | 'level_max') {
        let levels = this._getLevels();
        if (levels.min > levels.max) {
            let other = changed === 'level_min' ? 'level_max' : 'level_min';
            this._find(`[name="${other}"]`).val(changed === 'level_min' ? levels.min : levels.max);
        }

        this._refreshChanges();
    }

    /**
     * @private
     */
    _refreshChanges() {
        let $changes = describeAgreedRouteChanges(this._context!, this._getProposal())
            .map(change => $('<li>').text(change));

        this._find('.team_agree_impact').empty().append($changes);
    }

    /**
     * @private
     */
    _save() {
        let proposal = this._getProposal();
        let seenAgreedRoutes = this._context!.agreedRoutes.map(agreedRoute => ({
            id: agreedRoute.id,
            level_min: agreedRoute.levels.min,
            level_max: agreedRoute.levels.max,
        }));
        let data: Record<string, string | number | object[]> = {
            dungeon_route: proposal.publicKey,
            // An empty field reads as null
            team_lineup_id: proposal.lineupId ?? '',
            level_min: proposal.levels.min,
            level_max: proposal.levels.max,
            // jQuery leaves out an empty array
            seen_agreed_routes: seenAgreedRoutes.length === 0 ? '' : seenAgreedRoutes,
        };
        if (proposal.replacesId !== null) {
            data._method = 'PUT';
        }

        this._send(this._find('.team_agree_save'), this._getUrl(proposal.replacesId), data, 'js.team_agree_saved');
    }

    /**
     * @private
     */
    _remove() {
        this._send(this._find('.team_agree_remove'), this._getUrl(this._agreedRoute!.id), {_method: 'DELETE'}, 'js.team_agree_removed');
    }

    /**
     * @private
     */
    _send($trigger: JQuery, url: string, data: Record<string, string | number | object[]>, successKey: string) {
        this._showError(null);

        guardedAjaxClick($trigger, {
            type: 'POST',
            url: url,
            dataType: 'json',
            data: data,
            success: () => {
                showSuccessNotification(lang.get(successKey));
                this._close();
            },
            error: (xhr: JQuery.jqXHR) => this._showError(xhr),
        });
    }

    /**
     * @private
     */
    _showError(xhr: JQuery.jqXHR | null) {
        let message = '';
        if (xhr !== null) {
            let errors = Object.values((xhr.responseJSON?.errors ?? {}) as Record<string, string[]>).flat();
            // The message of a 404 names the missing model
            message = xhr.status === 404 ?
                lang.get('js.team_agree_gone') :
                errors.join(' ') || xhr.responseJSON?.message || lang.get('js.ajax_error_default');
        }

        this._find('.team_agree_error').prop('hidden', xhr === null);
        this._find('.team_agree_error_text').text(message);
        // Somebody else was first, or the agreed route is gone: only fresh data helps
        let isOutdated = xhr?.status === 409 || xhr?.status === 404;
        this._find('.team_agree_reload').prop('hidden', !isOutdated);
        if (isOutdated) {
            this._find('.team_agree_reload').trigger('focus');
        }
    }

    /**
     * @private
     */
    _close() {
        this._getModal().hide();
        this._options.onChanged();
    }

    /**
     * @private
     */
    _getUrl(agreedRouteId: number | null): string {
        return agreedRouteId === null ? this._options.agreedRouteUrl : `${this._options.agreedRouteUrl}/${agreedRouteId}`;
    }

    /**
     * @private
     */
    _getProposal(): AgreedRouteProposal {
        return {
            publicKey: this._target!.publicKey,
            lineupId: this._find('#team_agree_scope_lineup').is(':checked') ? this._context!.lineup!.id : null,
            levels: this._getLevels(),
            replacesId: this._agreedRoute?.id ?? null,
        };
    }

    /**
     * @private
     */
    _getLevels(): KeyLevels {
        return {
            min: parseInt(`${this._find('[name="level_min"]').val()}`),
            max: parseInt(`${this._find('[name="level_max"]').val()}`),
        };
    }

    /**
     * @private
     */
    _getModal() {
        return bootstrap.Modal.getOrCreateInstance(document.querySelector(this._options.dialogSelector)!);
    }

    /**
     * @private
     */
    _find(selector: string): JQuery {
        return $(this._options.dialogSelector).find(selector);
    }
}
