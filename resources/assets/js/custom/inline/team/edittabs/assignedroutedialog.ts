import {guardedAjaxClick, showSuccessNotification} from '../../layouts/app.ts';
import {
    type AssignedRoute,
    type AssignedRouteContext,
    type AssignedRouteProposal,
    describeAssignedRouteChanges,
    type KeyLevels,
} from './assignedroutechanges.ts';

export interface AssignedRouteDialogCallbacks {
    /** Called when what the page shows is out of date. */
    onChanged: () => void;
    /** Called when the dialog is gone, to put the focus back on the page. */
    onHidden: () => void;
}

export interface AssignedRouteDialogOptions extends AssignedRouteDialogCallbacks {
    dialogSelector: string;
    assignedRouteUrl: string;
}

/** The route the dialog is opened for. */
export interface AssignedRouteTarget {
    publicKey: string;
    title: string;
    levels: KeyLevels;
    /** Null to assign the route to more levels, else the assigned route to change. */
    assignedRouteId: number | null;
}

/**
 * Assigns a route to a range of key levels, or changes or removes such an assignment. The markup is
 * team/overview/assignmodal.blade.php.
 */
export class AssignedRouteDialog {
    declare _options: AssignedRouteDialogOptions;
    declare _context: AssignedRouteContext | null;
    declare _target: AssignedRouteTarget | null;
    declare _assignedRoute: AssignedRoute | null;

    constructor(options: AssignedRouteDialogOptions) {
        this._options = options;
        this._context = null;
        this._target = null;
        this._assignedRoute = null;
    }

    activate() {
        this._find('form').on('submit', submitEvent => {
            submitEvent.preventDefault();
            this._save();
        });
        this._find('[name="level_min"]').on('change', () => this._onLevelChanged('level_min'));
        this._find('[name="level_max"]').on('change', () => this._onLevelChanged('level_max'));
        this._find('[name="team_assign_scope"]').on('change', () => this._refreshChanges());
        this._find('.team_assign_remove').on('click', () => this._remove());
        this._find('.team_assign_reload').on('click', () => this._close());
        $(this._options.dialogSelector).on('hidden.bs.modal', () => this._options.onHidden());
    }

    open(target: AssignedRouteTarget, context: AssignedRouteContext) {
        this._target = target;
        this._context = context;
        this._assignedRoute = context.assignedRoutes.find(assignedRoute => assignedRoute.id === target.assignedRouteId) ?? null;

        let isChange = this._assignedRoute !== null;
        this._find('#team_assign_modal_title').text(lang.get(isChange ? 'js.team_assign_title_change' : 'js.team_assign_title'));
        this._find('.team_assign_route').text(target.title);
        this._find('.team_assign_save').text(lang.get(isChange ? 'js.team_assign_save_change' : 'js.team_assign_save'));
        this._find('.team_assign_remove').prop('hidden', !isChange);

        this._find('.team_assign_scope').prop('hidden', context.lineup === null);
        this._find('.team_assign_lineup_name').text(context.lineup?.name ?? '');
        // What a team assigns with a single lineup also has to count for the lineups it makes later
        let isForTeam = this._assignedRoute === null ?
            context.lineup === null || !context.hasLineupChoice :
            this._assignedRoute.lineupId === null;
        this._find('#team_assign_scope_team').prop('checked', isForTeam);
        this._find('#team_assign_scope_lineup').prop('checked', !isForTeam);

        this._setLevel('level_min', target.levels.min);
        this._setLevel('level_max', target.levels.max);

        this._showError(null);
        this._refreshChanges();
        this._getModal().show();
    }

    /**
     * An assigned route can be for levels that are not in the season, those have no option.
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
        let $changes = describeAssignedRouteChanges(this._context!, this._getProposal())
            .map(change => $('<li>').text(change));

        this._find('.team_assign_impact').empty().append($changes);
    }

    /**
     * @private
     */
    _save() {
        let proposal = this._getProposal();
        let seenAssignedRoutes = this._context!.assignedRoutes.map(assignedRoute => ({
            id: assignedRoute.id,
            level_min: assignedRoute.levels.min,
            level_max: assignedRoute.levels.max,
        }));
        let data: Record<string, string | number | object[]> = {
            dungeon_route: proposal.publicKey,
            // An empty field reads as null
            team_lineup_id: proposal.lineupId ?? '',
            level_min: proposal.levels.min,
            level_max: proposal.levels.max,
            // jQuery leaves out an empty array
            seen_assigned_routes: seenAssignedRoutes.length === 0 ? '' : seenAssignedRoutes,
        };
        if (proposal.replacesId !== null) {
            data._method = 'PUT';
        }

        this._send(this._find('.team_assign_save'), this._getUrl(proposal.replacesId), data, 'js.team_assign_saved');
    }

    /**
     * @private
     */
    _remove() {
        this._send(this._find('.team_assign_remove'), this._getUrl(this._assignedRoute!.id), {_method: 'DELETE'}, 'js.team_assign_removed');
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
                lang.get('js.team_assign_gone') :
                errors.join(' ') || xhr.responseJSON?.message || lang.get('js.ajax_error_default');
        }

        this._find('.team_assign_error').prop('hidden', xhr === null);
        this._find('.team_assign_error_text').text(message);
        // Somebody else was first, or the assigned route is gone: only fresh data helps
        let isOutdated = xhr?.status === 409 || xhr?.status === 404;
        this._find('.team_assign_reload').prop('hidden', !isOutdated);
        if (isOutdated) {
            this._find('.team_assign_reload').trigger('focus');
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
    _getUrl(assignedRouteId: number | null): string {
        return assignedRouteId === null ? this._options.assignedRouteUrl : `${this._options.assignedRouteUrl}/${assignedRouteId}`;
    }

    /**
     * @private
     */
    _getProposal(): AssignedRouteProposal {
        return {
            publicKey: this._target!.publicKey,
            lineupId: this._find('#team_assign_scope_lineup').is(':checked') ? this._context!.lineup!.id : null,
            levels: this._getLevels(),
            replacesId: this._assignedRoute?.id ?? null,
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
