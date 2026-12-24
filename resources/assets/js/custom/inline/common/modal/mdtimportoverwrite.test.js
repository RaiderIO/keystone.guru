// A real jQuery over a jsdom body stands in for the modal markup.
import {InlineCode} from '../../inlinecode.ts';
import {CommonModalMdtImportOverwrite} from './mdtimportoverwrite.ts';

global.$ = global.jQuery = require('jquery');

/**
 * @param {number|null} pendingDraftId
 * @returns {CommonModalMdtImportOverwrite}
 */
function makeModal(pendingDraftId) {
    document.body.innerHTML = `
        <input type="checkbox" id="discard_existing_draft">
        <button id="submit" disabled></button>
    `;

    return new CommonModalMdtImportOverwrite('test-id', 'common/modal/mdtimportoverwrite', {
        discardExistingDraftSelector: '#discard_existing_draft',
        submitSelector:               '#submit',
        pendingDraftId:               pendingDraftId,
    });
}

test('canSubmit_givenNoPreviewedString_returnsFalse', () => {
    // Arrange
    const modal = makeModal(null);

    // Act
    const canSubmit = modal.canSubmit();

    // Assert
    expect(canSubmit).toBe(false);
});

test('canSubmit_givenPreviewedStringAndNoPendingDraft_returnsTrue', () => {
    // Arrange
    const modal                  = makeModal(null);
    modal._previewedImportString = '!~MDT2~abc';

    // Act
    const canSubmit = modal.canSubmit();

    // Assert
    expect(canSubmit).toBe(true);
});

test('canSubmit_givenPendingDraftWithoutConfirmation_returnsFalse', () => {
    // Arrange
    const modal                  = makeModal(42);
    modal._previewedImportString = '!~MDT2~abc';

    // Act
    const canSubmit = modal.canSubmit();

    // Assert
    expect(canSubmit).toBe(false);
});

test('canSubmit_givenPendingDraftWithConfirmation_returnsTrue', () => {
    // Arrange
    const modal                  = makeModal(42);
    modal._previewedImportString = '!~MDT2~abc';
    $('#discard_existing_draft').prop('checked', true);

    // Act
    const canSubmit = modal.canSubmit();

    // Assert
    expect(canSubmit).toBe(true);
});

test('buildImportPayload_givenConfirmedPendingDraft_sendsDisplayedDraftId', () => {
    // Arrange
    const modal                  = makeModal(42);
    modal._previewedImportString = '!~MDT2~abc';
    $('#discard_existing_draft').prop('checked', true);

    // Act
    const payload = modal.buildImportPayload();

    // Assert
    expect(payload).toEqual({import_string: '!~MDT2~abc', discard_existing_draft_id: 42});
});

test('buildImportPayload_givenNoPendingDraft_neverSendsDraftId', () => {
    // Arrange
    const modal                  = makeModal(null);
    modal._previewedImportString = '!~MDT2~abc';
    $('#discard_existing_draft').prop('checked', true);

    // Act
    const payload = modal.buildImportPayload();

    // Assert
    expect(payload).toEqual({import_string: '!~MDT2~abc'});
});

test('buildImportPayload_givenUnconfirmedPendingDraft_neverSendsDraftId', () => {
    // Arrange
    const modal                  = makeModal(42);
    modal._previewedImportString = '!~MDT2~abc';

    // Act
    const payload = modal.buildImportPayload();

    // Assert
    expect(payload).toEqual({import_string: '!~MDT2~abc'});
});

test('importStringPasted_givenEarlierPreviewAnsweringAfterResetAndNewPaste_submitsLatestString', () => {
    // Arrange
    const modal    = makeModal(null);
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);
    global.Handlebars = {templates: {import_string_details_template: () => ''}};
    global.isUserAdmin = false;
    global.csrfToken = 'csrf';
    global.lang = {get: (key) => key};
    global.refreshTooltips = () => {};
    const answer = {dungeon: 'd', pulls: 1, paths: 0, lines: 0, arrows: 0, notes: 0, map_texts: 0, enemy_forces: 1, enemy_forces_max: 2, warnings: [], errors: []};

    try {
        modal._importStringPasted('!~MDT2~A');
        modal._reset();
        modal._importStringPasted('!~MDT2~B');

        // Act
        requests[1].success(answer);
        requests[0].success(answer);

        // Assert
        expect(modal.buildImportPayload().import_string).toBe('!~MDT2~B');
    } finally {
        $.ajax = ajax;
    }
});

test('renderDetails_givenMapTexts_showsTheirCount', () => {
    // Arrange
    const modal    = makeModal(null);
    const rendered = [];
    global.Handlebars = {templates: {import_string_details_template: (data) => rendered.push(...data.details) && ''}};
    global.lang = {get: (key) => key};

    // Act
    modal._renderDetails({dungeon: 'd', pulls: 1, paths: 0, lines: 0, arrows: 0, notes: 0, map_texts: 7, enemy_forces: 1, enemy_forces_max: 2, warnings: [], errors: []});

    // Assert
    expect(rendered).toContainEqual({key: 'js.mdt_map_texts', value: 7});
});

test('importStringPasted_givenPreviewFailing_hidesLoader', () => {
    // Arrange
    const modal = makeModal(null);
    $('body').append('<div id="loader"></div>');
    modal.options.loaderSelector = '#loader';
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);
    global.defaultAjaxErrorFn = () => {};

    try {
        modal._importStringPasted('!~MDT2~A');
        requests[0].beforeSend();

        // Act
        requests[0].error({}, 'error', 'Bad Request');
        requests[0].complete();

        // Assert
        expect($('#loader').css('display')).toBe('none');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenPreviewAnsweringAfterReset_keepsSubmitDisabled', () => {
    // Arrange
    const modal    = makeModal(null);
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);
    const answer = {dungeon: 'd', pulls: 1, paths: 0, lines: 0, arrows: 0, notes: 0, map_texts: 0, enemy_forces: 1, enemy_forces_max: 2, warnings: [], errors: []};

    try {
        modal._importStringPasted('!~MDT2~A');
        modal._reset();

        // Act
        requests[0].success(answer);

        // Assert
        expect(modal.canSubmit()).toBe(false);
        expect($('#submit').prop('disabled')).toBe(true);
    } finally {
        $.ajax = ajax;
    }
});
