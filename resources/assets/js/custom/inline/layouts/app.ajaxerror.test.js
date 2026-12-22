// ---------------------------------------------------------------------------
// defaultAjaxErrorFn is installed globally through $.ajaxSetup, so it also sees the requests we abort
// ourselves whenever a search is superseded (SearchHandler.search). Those aborts never got an HTTP response,
// so they used to surface as a '0: An error occurred while performing your request' notification the user
// could do nothing about (#3744).
//
// Notifications are asserted through the global Noty stub, which is what _showNotification() drives.
// ---------------------------------------------------------------------------
import {defaultAjaxErrorFn} from './app.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

const notifications = [];
globalThis.Noty = class {
    constructor(options) {
        notifications.push(options);
    }

    show() {
    }
};

describe('defaultAjaxErrorFn', () => {
    beforeEach(() => {
        notifications.length = 0;
    });

    test('defaultAjaxErrorFn_givenAbortedRequest_showsNoNotification', () => {
        // Arrange - an aborted request never received a response, hence status 0
        const xhr = {status: 0};

        // Act
        defaultAjaxErrorFn(xhr, 'abort', 'abort');

        // Assert
        expect(notifications).toHaveLength(0);
    });

    test('defaultAjaxErrorFn_givenServerError_showsNotificationWithStatusAndMessage', () => {
        // Arrange
        const xhr = {status: 500, responseJSON: {message: 'Invalid response from Raider.IO API'}};

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Internal Server Error');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].type).toBe('error');
        expect(notifications[0].text).toContain('500: Invalid response from Raider.IO API');
    });

    test.each([
        ['Message', {message: 'No route named Skip <first boss> & go'}, '404: No route named Skip <first boss> & go'],
        ['ValidationErrors', {errors: {title: ['Skip <first boss> & go is taken.']}}, '404: Skip <first boss> & go is taken. '],
    ])('defaultAjaxErrorFn_given%sWithAngleBrackets_showsTheTextAsSent', (label, responseJSON, expected) => {
        // Arrange
        const xhr = {status: 404, responseJSON: responseJSON};

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Not Found');

        // Assert - rendered the way Noty does, as HTML
        const $notification = $('<div>').html(notifications[0].text);
        expect($notification.text().trim()).toBe(expected.trim());
        expect($notification.children().toArray().map((element) => element.tagName)).toEqual(['I']);
    });

    test('defaultAjaxErrorFn_givenValidationErrors_showsTheValidationMessages', () => {
        // Arrange
        const xhr = {status: 422, responseJSON: {errors: {dungeonId: 'The dungeon id field is required.'}}};

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Unprocessable Content');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].text).toContain('422: The dungeon id field is required.');
    });

    test('defaultAjaxErrorFn_givenSeveralValidationErrors_showsEveryValidationMessage', () => {
        // Arrange
        const xhr = {
            status:       422,
            responseJSON: {errors: {dungeonId: 'The dungeon id field is required.', title: 'The title field is required.'}},
        };

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Unprocessable Content');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].text).toContain('422: The dungeon id field is required. The title field is required.');
    });

    test.each([
        [403, 'js.ajax_error_403'],
        [404, 'js.ajax_error_404'],
        [419, 'js.ajax_error_419'],
        [500, 'js.ajax_error_default'],
    ])('defaultAjaxErrorFn_givenStatus%sWithoutJson_showsTheMessageForThatStatus', (status, expectedMessage) => {
        // Arrange
        const xhr = {status: status};

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Error');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].type).toBe('error');
        expect(notifications[0].text).toContain(`${status}: ${expectedMessage}`);
    });

    test('defaultAjaxErrorFn_givenAnEmptyJsonMessage_keepsTheMessageForThatStatus', () => {
        // Arrange
        const xhr = {status: 404, responseJSON: {message: ''}};

        // Act
        defaultAjaxErrorFn(xhr, 'error', 'Not Found');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].text).toContain('404: js.ajax_error_404');
    });

    test('defaultAjaxErrorFn_givenNoResponseThatWasNotAborted_stillShowsANotification', () => {
        // Arrange - a dropped connection also has status 0, but the user does need to know about that one
        const xhr = {status: 0};

        // Act
        defaultAjaxErrorFn(xhr, 'error', '');

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].text).toContain('0: js.ajax_error_default');
    });
});
