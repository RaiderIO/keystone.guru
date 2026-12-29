// ---------------------------------------------------------------------------
// Instances are constructed directly rather than through `activate()`: the shared
// `$` stub in test/setup.js is not a real jQuery. Tests that need `_submit()` to
// run install their own `$` stub for the duration of the call.
// ---------------------------------------------------------------------------
import {InlineCode} from '../../inlinecode.ts';
import {CommonFormsAuthForm} from './authform.ts';

/**
 * @param {Object} options
 * @returns {CommonFormsAuthForm}
 */
function makeAuthform(options) {
    return new CommonFormsAuthForm('test-id', 'common/forms/authform', options);
}

describe('CommonFormsAuthForm._navigate', () => {
    let assignedHref;
    let reloadCount;

    beforeEach(() => {
        // jsdom refuses a real navigation, so stand in for the two things `_navigate` can do.
        assignedHref = null;
        reloadCount  = 0;

        delete window.location;
        window.location = {
            reload: () => {
                reloadCount++;
            },
            set href(url) {
                assignedHref = url;
            },
            get href() {
                return assignedHref;
            },
        };
    });

    it('_navigate_givenSuccessUrl_navigatesToThatUrl', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form', successUrl: 'https://keystone.guru'});

        // Act
        authform._navigate(authform.options.successUrl);

        // Assert
        expect(assignedHref).toBe('https://keystone.guru');
        expect(reloadCount).toBe(0);
    });

    it('_navigate_givenNullSuccessUrl_reloadsCurrentPage', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form', successUrl: null});

        // Act
        authform._navigate(authform.options.successUrl);

        // Assert
        expect(reloadCount).toBe(1);
        expect(assignedHref).toBeNull();
    });

    it('_navigate_givenMissingSuccessUrl_reloadsCurrentPage', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form'});

        // Act
        authform._navigate(authform.options.successUrl);

        // Assert
        expect(reloadCount).toBe(1);
        expect(assignedHref).toBeNull();
    });

    it('_navigate_givenEmptySuccessUrl_reloadsCurrentPage', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form', successUrl: ''});

        // Act
        authform._navigate(authform.options.successUrl);

        // Assert
        expect(reloadCount).toBe(1);
        expect(assignedHref).toBeNull();
    });
});

describe('CommonFormsAuthForm._submit', () => {
    /**
     * Runs `_submit()` against a jQuery stub whose `$.ajax` immediately invokes the success
     * callback, and reports what `_navigate()` was called with. This proves the success callback
     * is bound to the instance and hands its configured `successUrl` through.
     *
     * @param {Object} options
     * @returns {Array<string|null|undefined>}
     */
    function submitWithSuccessfulAjax(options) {
        const authform  = makeAuthform(options);
        const navigated = [];
        vi.spyOn(authform, '_navigate').mockImplementation((url) => {
            navigated.push(url);
        });

        // A chainable no-op stand-in for every jQuery collection `_submit()` touches.
        const $collection = {
            length:      0,
            val:         () => $collection,
            attr:        () => '/register',
            serialize:   () => '',
            find:        () => $collection,
            removeClass: () => $collection,
            removeAttr:  () => $collection,
            remove:      () => $collection,
            first:       () => $collection,
            trigger:     () => $collection,
        };

        const originalJQuery = globalThis.$;
        const $stub          = () => $collection;
        $stub.fn             = originalJQuery.fn;
        $stub.ajax           = (settings) => {
            settings.success();
            settings.complete();
        };

        globalThis.$ = $stub;

        try {
            authform._submit({preventDefault: () => {}});
        } finally {
            globalThis.$ = originalJQuery;
        }

        return navigated;
    }

    it('_submit_givenSuccessAndSuccessUrl_navigatesToTheSuccessUrl', () => {
        // Arrange & Act
        const navigated = submitWithSuccessfulAjax({formSelector: '#modal-register_form', successUrl: '/'});

        // Assert - registering from the modal on /register must land on the home page
        expect(navigated).toEqual(['/']);
    });

    it('_submit_givenSuccessWithoutSuccessUrl_reloadsTheCurrentPage', () => {
        // Arrange & Act
        const navigated = submitWithSuccessfulAjax({formSelector: '#modal-register_form', successUrl: null});

        // Assert - `_navigate` falls back to a reload for a null url (covered above)
        expect(navigated).toEqual([null]);
    });

    /**
     * A double-click fires two 'submit' events before the first request's response arrives. Uses
     * a `$.ajax` stub that never calls `success`/`error`/`complete`, so the first request stays
     * "in flight" for the duration of the test.
     *
     * @returns {number} how many times `$.ajax` was invoked
     */
    function submitTwiceWithoutCompletingFirstAjax() {
        const authform = makeAuthform({formSelector: '#modal-register_form', successUrl: null});

        const $collection = {
            length:      0,
            attr:        () => '/register',
            serialize:   () => '',
            find:        () => $collection,
            removeClass: () => $collection,
            removeAttr:  () => $collection,
            remove:      () => $collection,
            first:       () => $collection,
            trigger:     () => $collection,
        };

        let ajaxCallCount = 0;
        const originalJQuery = globalThis.$;
        const $stub          = () => $collection;
        $stub.fn              = originalJQuery.fn;
        $stub.ajax             = () => {
            ajaxCallCount++;
        };

        globalThis.$ = $stub;

        try {
            authform._submit({preventDefault: () => {}});
            authform._submit({preventDefault: () => {}});
        } finally {
            globalThis.$ = originalJQuery;
        }

        return ajaxCallCount;
    }

    it('_submit_givenSecondSubmitWhileFirstStillInFlight_ignoresTheSecondSubmit', () => {
        // Arrange & Act
        const ajaxCallCount = submitTwiceWithoutCompletingFirstAjax();

        // Assert
        expect(ajaxCallCount).toBe(1);
    });

    it('_submit_givenSubmitAfterAPreviousRequestCompleted_sendsTheRequest', () => {
        // Arrange - the first submit runs to completion (`complete` fires), so the in-flight flag
        // must have been cleared before the second submit on the same instance
        const authform = makeAuthform({formSelector: '#modal-register_form', successUrl: null});

        const $collection = {
            length:      0,
            attr:        () => '/register',
            serialize:   () => '',
            find:        () => $collection,
            removeClass: () => $collection,
            removeAttr:  () => $collection,
            remove:      () => $collection,
            first:       () => $collection,
            trigger:     () => $collection,
        };

        let ajaxCallCount = 0;
        const originalJQuery = globalThis.$;
        const $stub          = () => $collection;
        $stub.fn              = originalJQuery.fn;
        $stub.ajax             = (settings) => {
            ajaxCallCount++;
            settings.success();
            settings.complete();
        };

        globalThis.$ = $stub;

        try {
            // Act
            authform._submit({preventDefault: () => {}});
            authform._submit({preventDefault: () => {}});
        } finally {
            globalThis.$ = originalJQuery;
        }

        // Assert
        expect(ajaxCallCount).toBe(2);
    });
});

describe('CommonFormsAuthForm._renderErrors', () => {
    let previousJquery;
    let previousShowErrorNotification;

    beforeEach(() => {
        // `_renderErrors()` only walks and edits the DOM, so run it against a real jQuery
        previousJquery                     = globalThis.$;
        previousShowErrorNotification      = globalThis.showErrorNotification;
        globalThis.$                       = require('jquery');
        globalThis.showErrorNotification   = () => {};

        document.body.innerHTML = `
            <form id="modal-register_form">
                <div class="mb-3">
                    <input id="modal-register_email" name="email" class="form-control">
                </div>
                <div class="mb-3">
                    <div class="input-group">
                        <input id="modal-register_password" name="password" type="password" class="form-control">
                        <button id="modal-register_password_reveal" type="button">show</button>
                    </div>
                </div>
            </form>`;
    });

    afterEach(() => {
        globalThis.$                     = previousJquery;
        globalThis.showErrorNotification = previousShowErrorNotification;
        document.body.innerHTML          = '';
    });

    it('_renderErrors_givenErrorForInputInsideInputGroup_rendersTheMessageAfterTheGroup', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form'});

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {password: ['Too short.']});

        // Assert - not wedged between the input and its reveal button
        const group    = document.querySelector('.input-group');
        const feedback = group.nextElementSibling;
        expect(group.querySelector('.invalid-feedback')).toBeNull();
        expect(feedback.classList.contains('invalid-feedback')).toBe(true);
        expect(feedback.classList.contains('d-block')).toBe(true);
        expect(feedback.getAttribute('role')).toBe('alert');
        expect(feedback.textContent).toBe('Too short.');
        expect(document.querySelector('#modal-register_password').getAttribute('aria-invalid')).toBe('true');
    });

    it('_renderErrors_givenErrorForPlainInput_rendersTheMessageRightAfterTheInput', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form'});

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {email: ['Invalid e-mail.']});

        // Assert
        const feedback = document.querySelector('#modal-register_email').nextElementSibling;
        expect(feedback.classList.contains('invalid-feedback')).toBe(true);
        expect(feedback.textContent).toBe('Invalid e-mail.');
        expect(document.querySelector('#modal-register_email').classList.contains('is-invalid')).toBe(true);
    });

    it('_renderErrors_givenSeveralMessagesForOneField_joinsThemIntoOneFeedback', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form'});

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {email: ['Invalid e-mail.', 'Already taken.']});

        // Assert
        expect(document.querySelectorAll('.invalid-feedback')).toHaveLength(1);
        expect(document.querySelector('.invalid-feedback').textContent).toBe('Invalid e-mail. Already taken.');
    });

    it('_renderErrors_givenErrorsForTwoFields_focusesTheFirstInvalidInput', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-register_form'});

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {password: ['Too short.'], email: ['Invalid e-mail.']});

        // Assert - the first in the form, not the first in the response
        expect(document.activeElement).toBe(document.querySelector('#modal-register_email'));
    });

    it('_renderErrors_givenErrorForAFieldTheFormDoesNotHave_showsItAsANotification', () => {
        // Arrange
        const authform      = makeAuthform({formSelector: '#modal-register_form'});
        const notifications = [];
        globalThis.showErrorNotification = (text) => notifications.push(text);

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {
            email:    ['Invalid e-mail.'],
            throttle: ['Too many attempts.'],
            captcha:  'Captcha failed.',
        });

        // Assert
        expect(notifications).toEqual(['Too many attempts. Captcha failed.']);
        expect(document.querySelectorAll('.invalid-feedback')).toHaveLength(1);
    });

    it('_renderErrors_givenNotificationMessageWithAngleBrackets_showsTheMessageAsSent', () => {
        // Arrange
        const authform      = makeAuthform({formSelector: '#modal-register_form'});
        const notifications = [];
        globalThis.showErrorNotification = (text) => notifications.push(text);

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {name: ['The name <first boss> & go is taken.']});

        // Assert - rendered the way a notification does, as HTML
        const $notification = globalThis.$('<div>').html(notifications[0]);
        expect($notification.text()).toBe('The name <first boss> & go is taken.');
        expect($notification.children()).toHaveLength(0);
    });

    it('_renderErrors_givenOnlyFieldsTheFormHas_showsNoNotification', () => {
        // Arrange
        const authform      = makeAuthform({formSelector: '#modal-register_form'});
        const notifications = [];
        globalThis.showErrorNotification = (text) => notifications.push(text);

        // Act
        authform._renderErrors(globalThis.$('#modal-register_form'), {email: ['Invalid e-mail.']});

        // Assert
        expect(notifications).toEqual([]);
        expect(document.querySelectorAll('.invalid-feedback')).toHaveLength(1);
    });
});

describe('CommonFormsAuthForm after a failed request', () => {
    let previousJquery;
    let previousShowErrorNotification;
    let previousDefaultAjaxErrorFn;
    let defaultErrors;
    let request;

    beforeEach(() => {
        previousJquery                = globalThis.$;
        previousShowErrorNotification = globalThis.showErrorNotification;
        previousDefaultAjaxErrorFn    = globalThis.defaultAjaxErrorFn;
        globalThis.$                     = require('jquery');
        globalThis.showErrorNotification = () => {};
        defaultErrors                    = [];
        globalThis.defaultAjaxErrorFn    = (...args) => defaultErrors.push(args);
        vi.spyOn(globalThis.$, 'ajax').mockImplementation((settings) => {
            request = settings;
        });

        document.body.innerHTML = `
            <form id="modal-login_form">
                <input id="modal-login_email" name="email" class="form-control">
            </form>`;
    });

    afterEach(() => {
        globalThis.$                     = previousJquery;
        globalThis.showErrorNotification = previousShowErrorNotification;
        globalThis.defaultAjaxErrorFn    = previousDefaultAjaxErrorFn;
        document.body.innerHTML          = '';
    });

    it('_submit_givenAValidationFailure_rendersTheFieldErrorsInsteadOfTheDefaultToast', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-login_form'});

        // Act
        authform._submit({preventDefault: () => {}});
        request.error({status: 422, responseJSON: {errors: {email: ['These credentials do not match.']}}}, 'error', 'Unprocessable');

        // Assert
        expect(defaultErrors).toEqual([]);
        expect(document.querySelector('.invalid-feedback')?.textContent).toBe('These credentials do not match.');
    });

    it.each([
        ['AThrottledRequest', {status: 429, responseJSON: {message: 'Too Many Attempts.'}}],
        ['AnExpiredSession', {status: 419, responseJSON: {message: 'Page Expired'}}],
        ['AValidationFailureWithoutErrors', {status: 422, responseJSON: {message: 'Invalid.'}}],
        ['AValidationFailureWithoutJson', {status: 422}],
    ])('_submit_given%s_fallsBackToTheDefaultToast', (_, xhr) => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-login_form'});

        // Act
        authform._submit({preventDefault: () => {}});
        request.error(xhr, 'error', 'Failed');

        // Assert
        expect(defaultErrors).toEqual([[xhr, 'error', 'Failed']]);
        expect(document.querySelector('.invalid-feedback')).toBeNull();
    });
});

describe('CommonFormsAuthForm against a real form', () => {
    const jQuery = require('jquery');
    let previousJquery;
    let ajaxCalls;

    beforeEach(() => {
        previousJquery = globalThis.$;
        globalThis.$   = jQuery;
        ajaxCalls      = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation((settings) => {
            ajaxCalls.push(settings);
        });

        document.body.innerHTML = `
            <form id="modal-login_form" action="/login" method="POST">
                <input id="modal-login_email" name="email" class="form-control is-invalid" aria-invalid="true" value="a@b.c">
                <div class="invalid-feedback d-block" role="alert">Old error.</div>
                <input id="modal-login_password" name="password" type="password" class="form-control" value="hunter2">
                <button type="submit">Log in</button>
            </form>`;
    });

    afterEach(() => {
        globalThis.$            = previousJquery;
        document.body.innerHTML = '';
    });

    it('_submit_givenAForm_postsItsFieldsAsJsonToItsAction', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-login_form', successUrl: null});
        let prevented  = false;

        // Act
        authform._submit({preventDefault: () => {
            prevented = true;
        }});

        // Assert
        expect(prevented).toBe(true);
        expect(ajaxCalls).toHaveLength(1);
        expect(ajaxCalls[0].type).toBe('POST');
        expect(ajaxCalls[0].url).toBe('/login');
        expect(ajaxCalls[0].data).toBe('email=a%40b.c&password=hunter2');
        expect(ajaxCalls[0].headers).toEqual({'Accept': 'application/json'});
    });

    it('_submit_givenErrorsFromAnEarlierAttempt_clearsThemBeforePosting', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-login_form', successUrl: null});

        // Act
        authform._submit({preventDefault: () => {}});

        // Assert
        const email = document.querySelector('#modal-login_email');
        expect(email.classList.contains('is-invalid')).toBe(false);
        expect(email.hasAttribute('aria-invalid')).toBe(false);
        expect(document.querySelector('.invalid-feedback')).toBeNull();
    });

    it('_submit_givenAFailedRequest_allowsTheNextSubmit', () => {
        // Arrange
        const authform = makeAuthform({formSelector: '#modal-login_form', successUrl: null});
        vi.stubGlobal('defaultAjaxErrorFn', vi.fn());
        authform._submit({preventDefault: () => {}});
        ajaxCalls[0].error?.({status: 500}, 'error', 'Internal Server Error');
        ajaxCalls[0].complete();

        // Act
        authform._submit({preventDefault: () => {}});

        // Assert
        expect(defaultAjaxErrorFn).toHaveBeenCalledWith({status: 500}, 'error', 'Internal Server Error');
        expect(ajaxCalls).toHaveLength(2);
    });

    it('activate_givenTheFormIsSubmitted_postsItOnceNoMatterHowOftenActivated', () => {
        // Arrange - each request completes at once, so the in-flight guard cannot mask a second handler
        jQuery.ajax.mockImplementation((settings) => {
            ajaxCalls.push(settings);
            settings.complete();
        });
        const authform = makeAuthform({formSelector: '#modal-login_form', successUrl: null});
        authform.activate();
        authform.activate();

        // Act
        const event = new Event('submit', {bubbles: true, cancelable: true});
        document.querySelector('#modal-login_form').dispatchEvent(event);

        // Assert
        expect(event.defaultPrevented).toBe(true);
        expect(ajaxCalls).toHaveLength(1);
        expect(ajaxCalls[0].url).toBe('/login');
    });
});
