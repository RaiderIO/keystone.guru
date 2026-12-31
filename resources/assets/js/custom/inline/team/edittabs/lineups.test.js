import {installFakeNoty, shownTexts} from '../../../../test/noty.js';
import {TeamEditTabsLineups} from './lineups.ts';

const URL = '/ajax/team/abc/lineup';
const OPTIONS = {
    lineupUrl: URL,
    overviewInlineId: 'overview',
    settingsTabSelector: '#settings_tab',
    rootSelector: '#team_lineups',
    contentSelector: '.team_lineups_content',
    statusSelector: '#status',
    newSelector: '.team_lineups_new',
    settingsNewSelector: '#team_lineups_new',
    overviewSelector: '#team_overview',
    dialogSelector: '#dialog',
    classes: [],
};

/**
 * @param {number[]} ids
 * @param {number} assignedRoutes
 * @param {Object[]} members
 * @param {Object<number, number>} copyableRoutes By lineup id
 * @returns {string} What the server renders for these lineups
 */
function list(ids, assignedRoutes = 0, members = [], copyableRoutes = {}) {
    const items = ids.map((id, index) => `
        <li data-lineup='${JSON.stringify({id, name: `Lineup &lt;b&gt;${id}`, slots: []})}' data-assigned-routes="${assignedRoutes}" data-copyable-routes="${copyableRoutes[id] ?? 0}">
            <button id="team_lineup_up_${id}" class="team_lineups_move" data-direction="up" aria-disabled="${index === 0}"></button>
            <button id="team_lineup_down_${id}" class="team_lineups_move" data-direction="down" aria-disabled="${index === ids.length - 1}"></button>
            <button id="team_lineup_edit_${id}" class="team_lineups_edit"></button>
            <button id="team_lineup_delete_${id}" class="team_lineups_delete"></button>
        </li>`);

    return `<div class="team_lineups_content" data-members='${JSON.stringify(members)}'><ol>${items.join('')}</ol></div>`;
}

describe('TeamEditTabsLineups', () => {
    let previousGlobals;
    let notifications;
    let requests;
    let overview;
    let lineups;

    beforeEach(() => {
        previousGlobals = Object.fromEntries(['$', 'lang', 'bootstrap', 'Noty', 'Handlebars', '_inlineManager'].map(key => [key, globalThis[key]]));
        const jQuery = require('jquery');
        globalThis.$ = jQuery;
        globalThis.lang = {get: (key, replacements = {}) => [key, ...Object.values(replacements)].join('|')};
        globalThis.Handlebars = require('handlebars');
        globalThis.bootstrap = {Modal: {getOrCreateInstance: () => ({show: vi.fn(), hide: vi.fn()})}};
        overview = {showLineup: vi.fn()};
        globalThis._inlineManager = {getInlineCodeById: id => id === 'overview' ? overview : null};
        notifications = installFakeNoty();
        requests = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation(settings => {
            requests.push(settings);
        });
        document.body.innerHTML = `
            <a id="settings_tab"></a><div id="team_overview"><button id="team_overview_new_lineup" class="team_lineups_new"></button></div>
            <div id="team_lineups">${list([1, 2, 3])}</div><div id="status"></div><button id="team_lineups_new" class="team_lineups_new"></button>
            <div id="dialog"></div>`;
        lineups = new TeamEditTabsLineups('lineups', 'team/edittabs/lineups', OPTIONS);
        vi.spyOn(lineups._dialog, 'open').mockImplementation(() => undefined);
        lineups.activate();
    });

    afterEach(() => {
        $(document).off('click');
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    const click = id => document.getElementById(id).click();
    const ids = () => [...document.querySelectorAll('[data-lineup]')].map(item => JSON.parse(item.dataset.lineup).id);
    const succeed = (request, response = undefined) => {
        request.success?.(response);
        request.complete?.({}, 'success');
    };
    const confirmButton = index => notifications.at(-1).buttons[index].callback({close: () => undefined});

    it('new_givenTheButtonOnTheOverview_opensAnEmptyDialogAndShowsTheNewLineupThere', () => {
        // Act
        click('team_overview_new_lineup');
        succeed(requests[0], list([1, 2, 3]));
        lineups._dialog._options.onSaved({id: 9, name: 'New', slots: []}, true);

        // Assert
        expect(lineups._dialog.open).toHaveBeenCalledWith(null, [], []);
        expect(overview.showLineup).toHaveBeenCalledWith(9);
        expect(requests).toHaveLength(2);
        expect(requests[1]).toMatchObject({type: 'GET', url: URL});
    });

    it('new_givenRoutesAssignedSinceThePageWasOpened_offersThoseOfTheLineupsThatHaveAny', () => {
        // Act
        click('team_overview_new_lineup');
        const opensAtOnce = lineups._dialog.open.mock.calls.length;
        succeed(requests[0], list([1, 2, 3], 9, [], {1: 8, 3: 1}));

        // Assert
        expect(opensAtOnce).toBe(0);
        expect(lineups._dialog.open.mock.calls[0][2]).toEqual([
            {id: 1, name: 'Lineup <b>1', routeCount: 8},
            {id: 3, name: 'Lineup <b>3', routeCount: 1},
        ]);
    });

    it('new_givenADoubleClick_opensOneDialog', () => {
        // Act
        click('team_lineups_new');
        click('team_lineups_new');
        requests.forEach(request => succeed(request, list([1])));

        // Assert
        expect(lineups._dialog.open).toHaveBeenCalledTimes(1);
    });

    it('new_givenTheButtonInTheSettings_leavesTheOverviewAlone', () => {
        // Act
        click('team_lineups_new');
        succeed(requests[0], list([1, 2, 3]));
        lineups._dialog._options.onSaved({id: 9, name: 'New', slots: []}, true);

        // Assert
        expect(lineups._dialog.open).toHaveBeenCalledTimes(1);
        expect(overview.showLineup).not.toHaveBeenCalled();
    });

    it('hidingTheDialog_givenItsButtonIsStillThere_focusesItAndElseTheNewButton', () => {
        // Arrange
        click('team_overview_new_lineup');
        succeed(requests[0], list([1, 2, 3]));

        // Act
        lineups._dialog._options.onHidden();
        const afterFirst = document.activeElement.id;
        document.getElementById('team_overview').remove();
        lineups._dialog._options.onHidden();

        // Assert
        expect(afterFirst).toBe('team_overview_new_lineup');
        expect(document.activeElement.id).toBe('team_lineups_new');
    });

    it('showingTheSettings_givenChangesOnTheServer_showsThem', () => {
        // Act
        $('#settings_tab').trigger('shown.bs.tab');
        const requestCount = requests.length;
        requests.forEach(request => succeed(request, list([3, 4])));

        // Assert
        expect(requestCount).toBe(1);
        expect(ids()).toEqual([3, 4]);
    });

    it('edit_givenALineup_opensTheDialogWithWhatTheServerHasNow', () => {
        // Arrange
        const members = [{userId: 7, name: 'Joined since'}];
        document.getElementById('team_lineup_edit_2').focus();

        // Act
        click('team_lineup_edit_2');
        const opensAtOnce = lineups._dialog.open.mock.calls.length;
        requests.forEach(request => succeed(request, list([1, 2, 3], 0, members).replace('&lt;b&gt;2', 'renamed')));

        // Assert
        expect(opensAtOnce).toBe(0);
        expect(lineups._dialog.open).toHaveBeenCalledWith({id: 2, name: 'Lineup renamed', slots: []}, members, []);
        expect(document.activeElement.id).toBe('team_lineup_edit_2');
    });

    it('delete_givenADoubleClick_asksOnce', () => {
        // Act
        click('team_lineup_delete_2');
        click('team_lineup_delete_2');
        requests.slice().forEach(request => succeed(request, list([1, 2, 3])));

        // Assert
        expect(notifications.map(notification => notification.type)).toEqual(['confirm']);
    });

    it.each([
        ['TheSameLineup', 'team_lineup_edit_2', 2],
        ['ANewLineup', 'team_lineups_new', null],
    ])('edit_givenAClickOn%sBeforeTheListIsThere_opensOnlyThatOne', (name, secondButton, expectedId) => {
        // Act
        click('team_lineup_edit_2');
        click(secondButton);
        requests.slice().forEach(request => succeed(request, list([1, 2, 3])));

        // Assert
        expect(lineups._dialog.open.mock.calls.map(([lineup]) => lineup?.id ?? null)).toEqual([expectedId]);
    });

    it('edit_givenALineupThatIsGone_saysSoAndShowsTheRest', () => {
        // Act
        click('team_lineup_edit_2');
        succeed(requests[0], list([1, 3]));

        // Assert
        expect(lineups._dialog.open).not.toHaveBeenCalled();
        expect(shownTexts(notifications, 'error')).toEqual(['js.team_lineup_gone']);
        expect(ids()).toEqual([1, 3]);
    });

    it.each([[0, 'none'], [1, 'one'], [4, 'many']])('delete_given%iAssignedRoutes_saysWhatGoesWithIt', (count, key) => {
        // Act
        click('team_lineup_delete_2');
        succeed(requests[0], list([1, 2, 3], count));

        // Assert
        expect(shownTexts(notifications, 'confirm')).toEqual([
            `js.team_lineup_delete_confirm|Lineup &lt;b&gt;2<br><br>js.team_lineup_delete_routes_${key}|${count}`,
        ]);
        expect(requests).toHaveLength(1);
    });

    it('delete_givenConfirmation_deletesItAndMovesTheFocusToTheNewButton', () => {
        // Arrange
        click('team_lineup_delete_2');
        succeed(requests[0], list([1, 2, 3]));

        // Act
        confirmButton(0);
        succeed(requests[1]);
        succeed(requests[2], list([1, 3]));

        // Assert
        expect(requests[1]).toMatchObject({type: 'POST', url: `${URL}/2`, data: {_method: 'DELETE'}});
        expect(ids()).toEqual([1, 3]);
        expect(document.activeElement.id).toBe('team_lineups_new');
    });

    it('delete_givenCancel_keepsItAndReturnsTheFocus', () => {
        // Arrange
        click('team_lineup_delete_2');
        succeed(requests[0], list([1, 2, 3]));

        // Act
        confirmButton(1);

        // Assert
        expect(requests).toHaveLength(1);
        expect(document.activeElement.id).toBe('team_lineup_delete_2');
    });

    it('delete_givenSomebodyElseWasFirst_saysSoAndRefreshesTheList', () => {
        // Arrange
        click('team_lineup_delete_2');
        succeed(requests[0], list([1, 2, 3]));
        confirmButton(0);

        // Act
        requests[1].error({status: 404}, 'error', '');

        // Assert
        expect(shownTexts(notifications, 'error')).toEqual(['js.team_lineup_gone']);
        expect(requests[2]).toMatchObject({type: 'GET', url: URL});
    });

    it('delete_givenItFails_saysSoAndKeepsTheList', () => {
        // Arrange
        click('team_lineup_delete_2');
        succeed(requests[0], list([1, 2, 3]));
        confirmButton(0);

        // Act
        requests[1].error({status: 500, responseJSON: {message: 'Broken'}}, 'error', '');

        // Assert
        expect(shownTexts(notifications, 'error').join()).toContain('Broken');
        expect(requests).toHaveLength(2);
        expect(ids()).toEqual([1, 2, 3]);
    });

    it('move_givenDown_storesTheOrderKeepsTheFocusAndSaysWhereItIs', () => {
        // Act
        click('team_lineup_down_1');

        // Assert
        expect(ids()).toEqual([2, 1, 3]);
        expect(requests).toHaveLength(1);
        expect(requests[0]).toMatchObject({type: 'POST', url: `${URL}/order`, data: {_method: 'PUT', lineups: [2, 1, 3]}});
        expect(document.activeElement.id).toBe('team_lineup_down_1');
        expect(document.getElementById('status').textContent).toBe('js.team_lineup_moved|Lineup <b>1|2|3');
        expect(document.getElementById('team_lineup_up_2').getAttribute('aria-disabled')).toBe('true');
        expect(document.getElementById('team_lineup_up_1').getAttribute('aria-disabled')).toBe('false');
    });

    it('move_givenAButtonThatIsDisabledForAssistiveTechnology_doesNothing', () => {
        // Arrange
        document.getElementById('team_lineup_up_3').setAttribute('aria-disabled', 'true');

        // Act
        click('team_lineup_up_3');
        const afterRefusedMove = [ids(), requests.length];
        click('team_lineup_up_2');

        // Assert
        expect(afterRefusedMove).toEqual([[1, 2, 3], 0]);
        expect(ids()).toEqual([2, 1, 3]);
    });

    it('move_givenTwoMovesInARow_storesTheLastOrderAfterTheFirst', () => {
        // Act
        click('team_lineup_down_1');
        click('team_lineup_down_1');
        const requestsAtOnce = requests.length;
        succeed(requests[0]);
        succeed(requests.at(-1));

        // Assert
        expect(requestsAtOnce).toBe(1);
        expect(requests.map(request => request.data.lineups)).toEqual([[2, 1, 3], [2, 3, 1]]);
    });

    it('move_givenAListFromBeforeTheMove_keepsTheMove', () => {
        // Arrange
        $('#settings_tab').trigger('shown.bs.tab');
        click('team_lineup_down_1');

        // Act
        succeed(requests[0], list([1, 2, 3]));

        // Assert
        expect(ids()).toEqual([2, 1, 3]);
    });

    it('move_givenAListFromBeforeAMoveThatIsSavedByNow_keepsTheMoveAndShowsANewerList', () => {
        // Arrange
        $('#settings_tab').trigger('shown.bs.tab');
        click('team_lineup_down_1');
        succeed(requests[1]);

        // Act
        succeed(requests[0], list([1, 2, 3]));
        const afterOldList = ids();
        succeed(requests.at(-1), list([2, 1, 3, 4]));

        // Assert
        expect(afterOldList).toEqual([2, 1, 3]);
        expect(ids()).toEqual([2, 1, 3, 4]);
    });

    it('move_givenSomebodyElseAddedALineup_saysSoAndShowsTheListOfTheServer', () => {
        // Arrange
        click('team_lineup_down_1');

        // Act
        requests[0].error({status: 409, responseJSON: {message: 'Outdated'}}, 'error', '');
        requests[0].complete({}, 'error');
        requests.slice(1).forEach(request => succeed(request, list([1, 2, 3, 4])));

        // Assert
        expect(shownTexts(notifications, 'error').join()).toContain('Outdated');
        expect(ids()).toEqual([1, 2, 3, 4]);
    });
});
