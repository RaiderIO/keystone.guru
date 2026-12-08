// Renders the real upgrade draft snackbar template that DungeonMap adds for an upgrade draft, so the
// spacing between the draft notice and its buttons is asserted against the markup that ships.

global.$ = global.jQuery = require('jquery');

const fs = require('fs');
const path = require('path');
const HandlebarsRuntime = require('handlebars');

// DungeonMap only needs its base class to load; the handlers are bound on a bare prototype instance
global.Signalable = global.Signalable ?? class Signalable {
};
const DungeonMap = require('./dungeonmap');

const upgradeDraftSnackbarTemplate = HandlebarsRuntime.compile(
    fs.readFileSync(
        path.join(__dirname, '../handlebars/map_controls_snackbar_mapping_version_upgrade_draft.handlebars'),
        'utf8'
    )
);

/**
 * @param {Object} data
 * @returns {jQuery} The column holding the "What changed?" button.
 */
function renderDiffButtonColumn(data) {
    document.body.innerHTML = upgradeDraftSnackbarTemplate(data);

    return $('[data-bs-target="#mapping_version_upgrade_diff_modal"]').parent();
}

test('template_givenUpgradeDraft_padsDiffButtonAwayFromNotice', () => {
    // Arrange / Act
    const $diffButtonColumn = renderDiffButtonColumn({has_upgrade_diff: true});

    // Assert
    expect($diffButtonColumn.hasClass('col-auto')).toBe(true);
    expect($diffButtonColumn.hasClass('ps-2')).toBe(true);
    expect($diffButtonColumn.prev().hasClass('col')).toBe(true);
    expect($diffButtonColumn.prev().find('a')).toHaveLength(0);
});

test('template_givenUpgradeOfUrl_stillPadsDiffButtonAwayFromNoticeLink', () => {
    // Arrange / Act
    const $diffButtonColumn = renderDiffButtonColumn({
        upgrade_of_url: 'https://example.com/route/edit',
        has_upgrade_diff: true,
    });

    // Assert
    expect($diffButtonColumn.prev().find('a').attr('href')).toBe('https://example.com/route/edit');
    expect($diffButtonColumn.hasClass('ps-2')).toBe(true);
});

test('template_givenNoUpgradeDiff_offersApplyAndDiscardWithoutDiffButton', () => {
    // Arrange / Act
    const $diffButtonColumn = renderDiffButtonColumn({has_upgrade_diff: false});

    // Assert
    expect($diffButtonColumn).toHaveLength(0);
    expect($('.upgrade_draft_apply')).toHaveLength(1);
    expect($('.upgrade_draft_discard')).toHaveLength(1);
});

describe('DungeonMap._bindUpgradeDraftSnackbarHandlers', () => {
    /**
     * Renders the snackbar, binds its handlers and clicks Apply, answering the ajax call with $response.
     *
     * @param {Object} response
     */
    function clickApplyAnswering(response) {
        document.body.innerHTML = upgradeDraftSnackbarTemplate({has_upgrade_diff: false});
        window.history.replaceState({}, '', `${window.location.pathname}#draft`);
        global.confirm = vi.fn(() => true);
        global.showWarningNotification = vi.fn();
        $.ajax = vi.fn((options) => options.success(response));

        const dungeonMap = Object.create(DungeonMap.prototype);
        dungeonMap._bindUpgradeDraftSnackbarHandlers({
            getMappingVersionUpgradeApplyUrl:   () => '/route/apply',
            getMappingVersionUpgradeDiscardUrl: () => '/route/discard',
        });

        $('.upgrade_draft_apply').trigger('click');
    }

    test('applyClick_givenRefusedApply_showsWarningAndStaysOnDraft', () => {
        // Arrange / Act
        clickApplyAnswering({
            redirect_url: `${window.location.pathname}#reloaded`,
            warning:      'Kill every required enemy first',
        });

        // Assert
        expect($.ajax).toHaveBeenCalledTimes(1);
        expect(global.showWarningNotification).toHaveBeenCalledWith('Kill every required enemy first');
        expect(window.location.hash).toBe('#draft');
    });

    test('applyClick_givenAppliedDraft_followsRedirectWithoutWarning', () => {
        // Arrange / Act
        clickApplyAnswering({
            redirect_url: `${window.location.pathname}#original`,
            status:       'Draft applied',
        });

        // Assert
        expect(global.showWarningNotification).not.toHaveBeenCalled();
        expect(window.location.hash).toBe('#original');
    });
});
