/** A selector is looked up again when the request ends, so that it also finds elements drawn in the meantime. */
export type AjaxLoadingTarget = string | JQuery | HTMLElement;

/** What changes while the request runs, and is put back once it succeeded or failed. */
export interface AjaxLoadingState {
    show?: AjaxLoadingTarget;
    hide?: AjaxLoadingTarget;
    disable?: AjaxLoadingTarget;
}

export interface AjaxRequestOptions<T = unknown> extends Omit<JQuery.AjaxSettings, 'success' | 'error' | 'complete'> {
    success?: (response: T, textStatus: JQuery.Ajax.SuccessTextStatus, xhr: JQuery.jqXHR<T>) => void;
    /** Runs before the standard error notification, and does not replace it: see notifyError. */
    error?: (xhr: JQuery.jqXHR, textStatus: JQuery.Ajax.ErrorTextStatus, errorThrown: string) => void;
    complete?: (xhr: JQuery.jqXHR<T>, textStatus: JQuery.Ajax.TextStatus) => void;
    loading?: AjaxLoadingState;
    /**
     * False for a request that may fail silently, or whose failure the caller shows itself. A function decides per
     * response, for a caller that handles only some statuses. An aborted request never notifies.
     */
    notifyError?: boolean | ((xhr: JQuery.jqXHR) => boolean);
}

function toggleLoading({show, hide, disable}: AjaxLoadingState, isLoading: boolean): void {
    if (show !== undefined) {
        $(show as string).toggle(isLoading);
    }
    if (hide !== undefined) {
        $(hide as string).toggle(!isLoading);
    }
    if (disable !== undefined) {
        $(disable as string).prop('disabled', isLoading);
    }
}

/**
 * The one way to send an ajax request. The url comes in through the options of the Inline Code class, made with
 * route() in Blade.
 *
 * @returns The jqXHR: await it, or keep it to abort the request. Unlike a native promise it may be ignored, since a
 *          failure that nobody handles does not raise an unhandled rejection.
 */
export function ajaxRequest<T = unknown>(options: AjaxRequestOptions<T>): JQuery.jqXHR<T> {
    let {loading = {}, notifyError = true, beforeSend, error, complete, ...settings} = options;

    return $.ajax({
        ...settings,
        beforeSend: function (this: any, xhr: JQuery.jqXHR, ajaxSettings: any): false | void {
            // jQuery cancels the request then, and never calls complete
            if (beforeSend?.call(this, xhr, ajaxSettings) === false) {
                return false;
            }

            toggleLoading(loading, true);
        },
        error: function (this: any, xhr: JQuery.jqXHR, textStatus: JQuery.Ajax.ErrorTextStatus, errorThrown: string) {
            error?.call(this, xhr, textStatus, errorThrown);

            if (typeof notifyError === 'function' ? notifyError(xhr) : notifyError) {
                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
            }
        },
        complete: function (this: any, xhr: JQuery.jqXHR, textStatus: JQuery.Ajax.TextStatus) {
            toggleLoading(loading, false);
            complete?.call(this, xhr, textStatus);
        },
    });
}
