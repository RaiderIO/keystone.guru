import {THEME_DARKLY, THEME_LUX, THEME_XALATATH, cookieDefaultAttributes} from '../../constants.ts';
import {initTimedMarks} from '../common/dungeonroute/timedmark.ts';
import {InlineCode} from '../inlinecode.ts';

export interface LayoutsAppOptions {
    guest: boolean;
    /** The url of each theme's Bootstrap stylesheet, by theme */
    themeStylesheets: Record<string, string>;
}

export class LayoutsApp extends InlineCode {
    declare options: LayoutsAppOptions;
    private _pendingThemeStylesheet: HTMLLinkElement | null = null;

    activate() {
        super.activate();

        // Default error handler
        $.ajaxSetup({
            error: defaultAjaxErrorFn
        });

        // Fade out success messages. They're not too interesting
        $('#app_session_status_message').delay(7000).fadeOut(200);

        // Enable tooltips for all elements
        refreshTooltips();
        initTimedMarks();

        // Make sure select pickers are initialized
        refreshSelectPickers();

        if (this.options.guest) {
            this._newPassword('#register_password');
            this._newPassword('#modal-register_password');
        }

        $('[data-alert-dismiss-id]').unbind('click').bind('click', function () {
            let dismissId = $(this).data('alert-dismiss-id');
            // Cookie is now set to dismiss this alert permanently
            Cookies.set(`alert-dismiss-${dismissId}`, true, $.extend({expires: 30}, cookieDefaultAttributes));
        });

        // When in a model-based layout with tabs, make sure the selected_modal_id actually moves the page to another when changed
        let $selectedModal = $('#selected_model_id');
        if ($selectedModal.length > 0) {
            $selectedModal.bind('change', function () {
                window.location.href = $("option:selected", this).data('url');
            });
        }

        // Theme switch button
        const self = this;
        $('.theme_switch_btn').unbind('click').bind('click', function () {
            let theme = $(this).data('theme');
            let previousTheme = Cookies.get('theme');

            // Only when the theme has actually changed
            if (previousTheme !== theme) {
                // Switch images on the front page
                $(`.${previousTheme}_image`).hide();
                $(`.${theme}_image`).show();

                self._switchTheme(theme);

                Cookies.set('theme', theme, cookieDefaultAttributes);

                // Refresh the deme route
                let elem = (document.getElementById('demo_routes_iframe') as HTMLIFrameElement | null);
                if (elem !== null) {
                    elem.contentWindow!.location.reload();
                }
            }
        });

        // Route coverage route switch btn
        $('.new_route_style_switch_btn').unbind('click').bind('click', function () {
            let newRouteStyle = $(this).data('new-route-style');
            let previousNewRouteStyle = Cookies.get('route_coverage_new_route_style');

            // Only when the theme has actually changed
            if (previousNewRouteStyle !== newRouteStyle) {
                // Switch images on the front page
                $(`.new_route_style_create_${previousNewRouteStyle}`).hide()
                $(`.new_route_style_create_${newRouteStyle}`).show();

                Cookies.set('route_coverage_new_route_style', newRouteStyle, cookieDefaultAttributes);
            }
        });

        if (typeof Cookies.get('route_coverage_new_route_style') === 'undefined') {
            Cookies.set('route_coverage_new_route_style', 'search', cookieDefaultAttributes);
        }
    }

    /**
     * Loads the theme's stylesheet beside the current one, and changes the theme once it is there: without it, the
     * page has no Bootstrap at all.
     */
    _switchTheme(theme: string) {
        const current = document.getElementById('theme_stylesheet') as HTMLLinkElement;
        const next = document.createElement('link');
        next.rel = 'stylesheet';
        next.href = this.options.themeStylesheets[theme];
        next.addEventListener('load', () => {
            // Another theme was picked while this one was loading
            if (this._pendingThemeStylesheet !== next) {
                next.remove();
                return;
            }

            if (theme === THEME_LUX) {
                $('.navbar-dark').removeClass('navbar-dark').addClass('navbar-light');
            } else if (theme === THEME_DARKLY || theme === THEME_XALATATH) {
                $('.navbar-light').removeClass('navbar-light').addClass('navbar-dark');
            }

            $('html').removeClass(`${THEME_LUX} ${THEME_DARKLY} ${THEME_XALATATH}`).addClass(theme);

            current.remove();
            next.id = 'theme_stylesheet';
        });

        this._pendingThemeStylesheet = next;
        // Not at the end of the head: the shared stylesheets have to keep winning over Bootstrap
        current.after(next);
    }

    /**
     * Initiates a password checker on a 'enter your password' input.
     */
    _newPassword(selector: string) {
        let $selector = $(selector);
        if ($selector.length > 0) {
            $selector.passwordStrength({
                shortPass: lang.get('js.min_password_length'),
                badPass: lang.get('js.weak'),
                goodPass: lang.get('js.medium'),
                strongPass: lang.get('js.strong'),
                minimumLength: 8
            });
        }
    }
}

/**
 * The default function that should be called when an ajax request fails (error handler)
 */
export function defaultAjaxErrorFn(xhr: JQuery.jqXHR, textStatus: string, errorThrown?: string) {
    // We abort in-flight requests ourselves whenever they're superseded (see SearchHandler.search) - that is
    // not a failure the user needs to know about. It'd show up as a '0: ...' notification since an aborted
    // request never got a response, i.e. xhr.status is 0 (#3744).
    if (textStatus === 'abort') {
        return;
    }

    let message = lang.get('js.ajax_error_default');

    switch (xhr.status) {
        case 403:
            message = lang.get('js.ajax_error_403');
            break;
        case 404:
            message = lang.get('js.ajax_error_404');
            break;
        case 419:
            message = lang.get('js.ajax_error_419');
            break;
    }

    // If json was set
    if (typeof xhr.responseJSON === 'object') {
        // There were Laravel errors
        if (typeof xhr.responseJSON.errors === 'object') {
            let errors = xhr.responseJSON.errors;
            message = '';
            // Extract them and put them in the response string.
            for (let key in errors) {
                if (errors.hasOwnProperty(key)) {
                    message += errors[key] + ' ';
                }
            }
        } else if (typeof xhr.responseJSON.message === 'string') {
            if (xhr.responseJSON.message.length > 0) {
                message = xhr.responseJSON.message;
            }
        }
    }

    // Notifications render their text as HTML, and a message from the server is plain text
    showErrorNotification(`${xhr.status}: ${$('<div>').text(message).html()}`);
}

/**
 * Wraps a $.ajax() call with an in-flight guard keyed on the triggering element, so a double-click
 * (or double-tap) on the same button does not fire the request twice before the first response
 * comes back - both would race each other server-side. The element is disabled for the duration
 * of the request, both to enforce the guard and to give the user visible feedback that the click
 * registered.
 *
 * Unlike a guard flag on a class instance, keying on the element lets one handler shared across
 * many rows (e.g. a per-row delete button) guard each row independently instead of blocking every
 * other row while one request is in flight.
 *
 * @param trigger The element (or selector) the click came from
 * @param ajaxSettings Passed through to $.ajax(); its own `complete` callback(s) still
 *   run, in `this`-context, same as they would without the guard - `complete` may be a function or
 *   (per jQuery) an array of functions
 * @returns The jqXHR, or undefined if a request for this trigger was already in flight
 */
export function guardedAjaxClick(trigger: JQuery | Element | string, ajaxSettings: JQuery.AjaxSettings): JQuery.jqXHR | undefined {
    let $trigger = $((trigger as any));

    if ($trigger.data('ajaxInFlight')) {
        return undefined;
    }
    $trigger.data('ajaxInFlight', true).prop('disabled', true);

    let originalComplete = ajaxSettings.complete;
    let originalCallbacks = Array.isArray(originalComplete)
        ? originalComplete
        : (typeof originalComplete === 'function' ? [originalComplete] : []);

    return $.ajax(Object.assign({}, ajaxSettings, {
        complete: function (xhr: JQuery.jqXHR, textStatus: JQuery.Ajax.TextStatus) {
            $trigger.data('ajaxInFlight', false).prop('disabled', false);

            for (let callback of originalCallbacks) {
                callback.call(this, xhr, textStatus);
            }
        }
    }));
}

/**
 * @private
 */
export function _hideTooltips(this: Element) {
    let tooltip = bootstrap.Tooltip.getInstance(this);
    if (tooltip !== null) {
        tooltip.hide();
    }
}

/**
 * Refreshes fancy tooltips on all elements that request for them.
 */
export function refreshTooltips($element: JQuery | null = null): JQuery | null {
    // console.warn('refreshing tooltips', $element);
    if (!isMobile()) {
        if ($element === null) {
            refreshTooltips($('[data-bs-toggle="tooltip"]'));
            refreshTooltips($('[data-tooltip="tooltip"]'));
        } else {
            $('.tooltip').remove();
            $element.each(function () {
                let existingTooltip = bootstrap.Tooltip.getInstance(this);
                if (existingTooltip === null) {
                    new bootstrap.Tooltip(this);
                    return;
                }

                // Never dispose() here: Bootstrap runs a hide's queued callback up to a fade later, also when
                // the bubble is gone from the page, and that callback throws on a disposed instance.
                existingTooltip.hide();
                existingTooltip.enable();

                // Bootstrap reads `title` only when it constructs the tooltip, and each show from
                // `data-bs-original-title`. No `title` attribute keeps the last text, an empty one means no tooltip.
                let title = this.getAttribute('title');
                if (title !== null) {
                    // Bootstrap copies the first title to `aria-label` on an element without text or a label of its own.
                    let label = this.getAttribute('aria-label');
                    let isTitleLabel = label
                        ? label === this.getAttribute('data-bs-original-title')
                        : this.textContent.trim() === '';
                    if (isTitleLabel && title) {
                        this.setAttribute('aria-label', title);
                    } else if (isTitleLabel) {
                        this.removeAttribute('aria-label');
                    }

                    this.setAttribute('data-bs-original-title', title);
                    this.removeAttribute('title');
                }
            });
            $element.unbind('click', _hideTooltips)
                .bind('click', _hideTooltips);
        }
    }
    return $element;
}

/**
 * Does the same as above, but then on a jQuery function
 */
$.fn.refreshTooltips = function () {
    return refreshTooltips($(this))!;
}

export function toggleTooltips(enabled: boolean, $element: JQuery) {
    if (!isMobile()) {
        $('.tooltip').remove();
        $element.unbind('click', _hideTooltips)
            .each(function () {
                let tooltip = bootstrap.Tooltip.getInstance(this);
                if (tooltip !== null) {
                    enabled ? tooltip.enable() : tooltip.disable();
                }
            });
    }
}

/**
 * Does the same as above, but then on a jQuery function
 */
$.fn.toggleTooltips = function (enabled = true) {
    return toggleTooltips(enabled, $(this));
}

$.fn.if = function (condition: boolean, closure: () => void) {
    if (condition) {
        closure();
    }

    return this;
}

// refreshSelectPickers() is provided globally by resources/assets/js/selectpicker.ts (via bootstrap.ts)

export function _showNotification(opts: Noty.Options) {
    new Noty($.extend({
        theme: 'keystoneguru',
        timeout: 4000
    }, opts)).show();
}

export function _showConfirm(opts: Noty.Options) {
    let n = new Noty($.extend({
        theme: 'keystoneguru',
        layout: 'center',
        modal: true
    }, opts));
    n.show();
}

/** The labels and classes name a destructive action on its buttons. */
export type ConfirmYesCancelOptions = Noty.Options & {
    yesLabel?: string;
    yesClass?: string;
    cancelLabel?: string;
    cancelClass?: string;
};

export function showConfirmYesCancel(text: string, yesCallback: (() => void) | null, noCallback: (() => void) | null, opts: ConfirmYesCancelOptions = {}) {
    let {
        yesLabel = lang.get<string>('js.yes_label'),
        yesClass = 'btn btn-success me-1',
        cancelLabel = lang.get<string>('js.cancel_label'),
        cancelClass = 'btn btn-danger',
        ...notyOpts
    } = opts;

    _showConfirm($.extend({
            type: 'confirm',
            text: text,
            buttons: [
                Noty.button(yesLabel, yesClass, function (n: Noty) {
                    if (typeof yesCallback === 'function') {
                        yesCallback();
                    }
                    n.close();
                }, {id: 'yes-button', 'data-status': 'ok'}),

                Noty.button(cancelLabel, cancelClass, function (n: Noty) {
                    if (typeof noCallback === 'function') {
                        noCallback();
                    }
                    n.close();
                })
            ]
        }, notyOpts)
    );
}

export function showConfirmFinished(text: string, doneCallback: (() => void) | null = null, opts: Noty.Options = {}) {
    _showConfirm($.extend({
            type: 'confirm',
            text: text,
            buttons: [
                Noty.button(lang.get('js.finished_label'), 'btn btn-success me-1', function (n: Noty) {
                    if (typeof doneCallback === 'function') {
                        doneCallback();
                    }
                    n.close();
                }, {'data-status': 'ok'}),
            ]
        }, opts)
    );
}

/**
 * Shows a success notification message.
 * @param text The text to display.
 */
export function showSuccessNotification(text: string, opts: Noty.Options = {}) {
    _showNotification($.extend({type: 'success', text: '<i class="fas fa-check-circle"></i> ' + text}, opts));
}

/**
 * Shows an info notification message.
 * @param text The text to display.
 */
export function showInfoNotification(text: string, opts: Noty.Options = {}) {
    _showNotification($.extend({type: 'info', text: '<i class="fas fa-info-circle"></i> ' + text}, opts));
}

/**
 * Error handler for the MDT export requests. Their url carries a signature minted when the page was
 * rendered (#4538), so the one failure a user can actually act on is an expired one - which the
 * generic 403 message ('you are not authorized') would send them looking in entirely the wrong place.
 **/
export function mdtExportAjaxErrorFn(xhr: JQuery.jqXHR, textStatus: string, errorThrown?: string) {
    if (xhr.status === 403) {
        showErrorNotification(lang.get('js.mdt_export_url_expired'));

        return;
    }

    defaultAjaxErrorFn(xhr, textStatus, errorThrown);
}

/**
 * Shows a warning notification message.
 * @param text The text to display.
 */
export function showWarningNotification(text: string, opts: Noty.Options = {}) {
    _showNotification($.extend({type: 'warning', text: '<i class="fas fa-exclamation-triangle"></i> ' + text}, opts));
}

/**
 * Shows an error notification message.
 * @param text The text to display.
 */
export function showErrorNotification(text: string, opts: Noty.Options = {}) {
    _showNotification($.extend({type: 'error', text: '<i class="fas fa-times-circle"></i> ' + text}, opts));
}
