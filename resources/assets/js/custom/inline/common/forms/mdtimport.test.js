// `mdtimport.js` is concatenated into a bundle in the browser and extends the bare `InlineCode` global,
// so it must be on `globalThis` before the class body is evaluated. A real jQuery over a jsdom body stands in for
// the import form markup.

global.$ = global.jQuery = require('jquery');

const {InlineCode}    = require('../../inlinecode');
globalThis.InlineCode = InlineCode;

const {CommonFormsMdtimport} = require('./mdtimport');

const answer = {
    dungeon:                    'd',
    affixes:                    [],
    pulls:                      1,
    paths:                      0,
    lines:                      0,
    arrows:                     0,
    notes:                      0,
    enemy_forces:               1,
    enemy_forces_max:           2,
    has_this_weeks_affix_group: true,
    warnings:                   [],
    errors:                     [],
};

/**
 * @returns {CommonFormsMdtimport}
 */
function makeForm() {
    document.body.innerHTML = `
        <div class="tab-pane">
            <textarea class="import_mdt_string_textarea"></textarea>
            <input type="hidden" class="import_string" value="">
            <div class="import_mdt_string_loader"></div>
            <div class="import_mdt_string_details"></div>
            <div class="mdt_string_warnings"></div>
            <div class="mdt_string_errors"></div>
            <input type="checkbox" id="import_as_this_week">
            <div class="import_as_this_week_container"></div>
            <div class="import_mdt_string_reset_btn"></div>
            <input type="submit" disabled>
        </div>
    `;

    let form = new CommonFormsMdtimport('test-id', 'common/forms/mdtimport', {
        temporaryRouteSelector:  '#mdt_import_sandbox',
        mdtImportTeamIdSelector: '#mdt_import_team_id_select',
    });
    form.activate();

    return form;
}

/**
 * @param {string} importString
 * @returns {{originalEvent: {clipboardData: {getData: function(): string}}}}
 */
function pasteEvent(importString) {
    return {originalEvent: {clipboardData: {getData: () => importString}}};
}

beforeEach(() => {
    global.Handlebars = {templates: {import_string_details_template: (data) => data.details.map((detail) => detail.value).join('|')}};
    global.getHandlebarsDefaultVariables = () => ({});
    global.lang = {get: (key) => key};
    global.refreshTooltips = () => {};
});

test('importStringPasted_givenEarlierDetailsAnsweringAfterResetAndNewPaste_showsLatestDetails', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));
        form._resetMdtModal();
        form._importStringPasted(pasteEvent('!~MDT2~B'));

        // Act
        requests[1].success({...answer, dungeon: 'latest'});
        requests[0].success({...answer, dungeon: 'earlier'});

        // Assert
        expect($('.import_mdt_string_details').html()).toContain('latest');
        expect($('.import_mdt_string_details').html()).not.toContain('earlier');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenDetailsAnsweringAfterReset_keepsSubmitDisabled', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));
        form._resetMdtModal();

        // Act
        requests[0].success(answer);

        // Assert
        expect($('input[type="submit"]').prop('disabled')).toBe(true);
        expect($('.import_mdt_string_details').html()).toBe('');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenCurrentDetailsAnswer_enablesSubmit', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));

        // Act
        requests[0].success({...answer, dungeon: 'current'});

        // Assert
        expect($('input[type="submit"]').prop('disabled')).toBe(false);
        expect($('.import_mdt_string_details').html()).toContain('current');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenEarlierRequestCompletingWhileNewerIsPending_keepsLoaderVisible', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));
        requests[0].beforeSend();
        form._resetMdtModal();
        form._importStringPasted(pasteEvent('!~MDT2~B'));
        requests[1].beforeSend();

        // Act
        requests[0].complete();

        // Assert
        expect($('.import_mdt_string_loader').css('display')).not.toBe('none');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenDetailsFailing_hidesLoader', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);
    global.defaultAjaxErrorFn = () => {};

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));
        requests[0].beforeSend();

        // Act
        requests[0].error({}, 'error', 'Bad Request');
        requests[0].complete();

        // Assert
        expect($('.import_mdt_string_loader').css('display')).toBe('none');
    } finally {
        $.ajax = ajax;
    }
});

test('importStringPasted_givenEarlierDetailsFailingAfterResetAndNewPaste_keepsLatestDetails', () => {
    // Arrange
    const form     = makeForm();
    const requests = [];
    const ajax     = $.ajax;
    $.ajax         = (options) => requests.push(options);
    let errorShown = false;
    global.defaultAjaxErrorFn = () => {
        errorShown = true;
    };

    try {
        form._importStringPasted(pasteEvent('!~MDT2~A'));
        form._resetMdtModal();
        form._importStringPasted(pasteEvent('!~MDT2~B'));
        requests[1].success({...answer, dungeon: 'latest'});

        // Act
        requests[0].error({}, 'error', 'Bad Request');

        // Assert
        expect(errorShown).toBe(false);
        expect($('.import_mdt_string_details').html()).toContain('latest');
        expect($('input[type="submit"]').prop('disabled')).toBe(false);
    } finally {
        $.ajax = ajax;
    }
});
