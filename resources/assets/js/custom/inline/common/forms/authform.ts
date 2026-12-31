import {ajaxRequest} from '../../../ajaxrequest.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonFormsAuthFormOptions {
    formSelector: string;
    /**
     * URL to navigate to on success instead of reloading the current
     *  page. Set by the blade when the current page is a guest-only page (anything behind the `guest`
     *  middleware) which the now-authenticated user cannot stay on.
     */
    successUrl: string | null;
}

/**
 * Submits a login/register form over AJAX so that validation failures render inside the modal the
 * form is in, instead of navigating to a full page and losing the user's page state (route being
 * edited, live session presence etc.).
 */
export class CommonFormsAuthForm extends InlineCode {

    declare options: CommonFormsAuthFormOptions;
    declare _submitInFlight: boolean | undefined;

    activate() {
        super.activate();

        $(this.options.formSelector).unbind('submit').bind('submit', this._submit.bind(this));
    }

    /**
     * @private
     */
    _submit(event: JQuery.TriggeredEvent) {
        event.preventDefault();

        // A double-click (or double-tap) fires two 'submit' events before the first request
        // completes; both would pass client-side validation and race each other server-side
        if (this._submitInFlight) {
            return;
        }
        this._submitInFlight = true;

        let $form = $(this.options.formSelector);

        this._clearErrors($form);

        ajaxRequest({
            type: 'POST',
            url: $form.attr('action'),
            data: $form.serialize(),
            // Make Laravel's expectsJson() return true so a ValidationException renders as a
            // 422 JSON response instead of a redirect (which would eject the user out of the modal)
            headers: {
                'Accept': 'application/json',
            },
            success: function (this: CommonFormsAuthForm) {
                this._navigate(this.options.successUrl);
            }.bind(this),
            error: this._onError.bind(this),
            notifyError: (xhr) => !this._hasValidationErrors(xhr),
            complete: function (this: CommonFormsAuthForm) {
                this._submitInFlight = false;
            }.bind(this),
        });
    }

    /**
     * Navigates away after a successful login/registration.
     *
     * Without a successUrl we reload rather than following the response's redirect - the user
     * logged in from this page, so this page is where they want to be, now authenticated. That
     * breaks down when the modal was opened on a guest-only page (/login, /register, the password
     * reset flow): reloading it bounces off the `guest` middleware to the home page, and that extra
     * hop ages out the flashed "registered successfully" message before anything renders it. The
     * blade hands us the home page URL in that case so we get there in one hop with the flash
     * intact.
     *
     * @private
     */
    _navigate(successUrl: string | null) {
        if (typeof successUrl === 'string' && successUrl.length > 0) {
            window.location.href = successUrl;
        } else {
            window.location.reload();
        }
    }

    /**
     * @private
     */
    _onError(xhr: JQuery.jqXHR) {
        if (this._hasValidationErrors(xhr)) {
            this._renderErrors($(this.options.formSelector), xhr.responseJSON.errors);
        }
    }

    /**
     * Anything else - throttled (429), expired session (419), server error - gets the standard notification.
     *
     * @private
     */
    _hasValidationErrors(xhr: JQuery.jqXHR): boolean {
        return xhr.status === 422 && typeof xhr.responseJSON === 'object' && typeof xhr.responseJSON.errors === 'object';
    }

    /**
     * Renders Laravel's {errors: {field: [messages]}} 422 response as Bootstrap field-level errors.
     *
     * @private
     */
    _renderErrors($form: JQuery, errors: Record<string, string | string[]>) {
        let unmatched = [];

        for (let key in errors) {
            if (!errors.hasOwnProperty(key)) {
                continue;
            }

            let messages = errors[key];
            let message = Array.isArray(messages) ? messages.join(' ') : messages;

            let $input = $form.find(`[name="${key}"]`).last();
            if ($input.length > 0) {
                $input.addClass('is-invalid').attr('aria-invalid', 'true');
                // A password input shares an .input-group with its reveal button; the message goes
                // below the whole group, not wedged between the two
                let $inputGroup = $input.closest('.input-group');
                // d-block: the theme build prefixes Bootstrap's `.is-invalid ~ .invalid-feedback`
                // display rule under the theme class, which breaks it - show it explicitly
                $('<div class="invalid-feedback d-block" role="alert">').text(message)
                    .insertAfter($inputGroup.length > 0 ? $inputGroup : $input);
            } else {
                unmatched.push(message);
            }
        }

        if (unmatched.length > 0) {
            // Notifications render their text as HTML, and a validation message is plain text
            showErrorNotification($('<div>').text(unmatched.join(' ')).html());
        }

        $form.find('.is-invalid').first().trigger('focus');
    }

    /**
     * @private
     */
    _clearErrors($form: JQuery) {
        $form.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
        $form.find('.invalid-feedback').remove();
    }
}
