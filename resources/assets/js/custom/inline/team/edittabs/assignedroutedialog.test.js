import {installFakeNoty, shownTexts} from '../../../../test/noty.js';
import {AssignedRouteDialog} from './assignedroutedialog.ts';

const URL = '/ajax/team/abc/assignedroute';

describe('AssignedRouteDialog', () => {
    let previousGlobals;
    let notifications;
    let modal;
    let onChanged;
    let onHidden;
    let ajax;
    let dialog;

    beforeEach(() => {
        previousGlobals = {$: globalThis.$, lang: globalThis.lang, bootstrap: globalThis.bootstrap, Noty: globalThis.Noty};
        const jQuery = require('jquery');
        globalThis.$ = jQuery;
        globalThis.lang = {get: (key, replacements = {}) => [key, ...Object.values(replacements)].join('|')};
        notifications = installFakeNoty();
        modal = {show: vi.fn(), hide: vi.fn()};
        globalThis.bootstrap = {Modal: {getOrCreateInstance: () => modal}};
        const levels = [...Array(24).keys()].map(index => `<option value="${index + 2}"></option>`).join('');
        document.body.innerHTML = `
            <div id="dialog">
                <form>
                    <h2 id="team_assign_modal_title"></h2><p class="team_assign_route"></p>
                    <fieldset class="team_assign_scope">
                        <input type="radio" name="team_assign_scope" id="team_assign_scope_lineup"><label class="team_assign_lineup_name"></label>
                        <input type="radio" name="team_assign_scope" id="team_assign_scope_team">
                    </fieldset>
                    <select name="level_min">${levels}</select><select name="level_max">${levels}</select>
                    <ul class="team_assign_impact"></ul>
                    <div class="team_assign_error" hidden><span class="team_assign_error_text"></span><button type="button" class="team_assign_reload"></button></div>
                    <button type="submit" class="team_assign_save"></button><button type="button" class="team_assign_remove"></button>
                </form>
            </div>`;
        ajax = vi.spyOn(jQuery, 'ajax').mockImplementation(() => undefined);
        onChanged = vi.fn();
        onHidden = vi.fn();
        dialog = new AssignedRouteDialog({dialogSelector: '#dialog', assignedRouteUrl: URL, onChanged, onHidden});
        dialog.activate();
    });

    afterEach(() => {
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
    });

    /**
     * @param {Object} target
     * @param {Object} context
     */
    function open(target = {}, context = {}) {
        dialog.open(
            {publicKey: 'new', title: '<b>New</b>', levels: {min: 6, max: 9}, assignedRouteId: null, ...target},
            {
                lineup: {id: 7, name: 'Brewmaster'},
                hasLineupChoice: true,
                assignedRoutes: [{id: 3, lineupId: null, levels: {min: 2, max: 10}, publicKey: 'old', title: 'Old'}],
                ...context,
            },
        );
    }

    /**
     * @returns {string[]}
     */
    function impact() {
        return [...document.querySelectorAll('.team_assign_impact li')].map(item => item.textContent);
    }

    it('open_givenANewAssignment_prefillsTheRouteForTheChosenLineup', () => {
        // Act
        open();

        // Assert
        expect(modal.show).toHaveBeenCalledTimes(1);
        expect(document.querySelector('.team_assign_route').textContent).toBe('<b>New</b>');
        expect(document.querySelector('[name="level_min"]').value).toBe('6');
        expect(document.querySelector('[name="level_max"]').value).toBe('9');
        expect(document.querySelector('#team_assign_scope_lineup').checked).toBe(true);
        expect(document.querySelector('.team_assign_remove').hidden).toBe(true);
        expect(impact()).toEqual([]);
    });

    it.each([
        [{min: 1, max: 30}, ['2', '25']],
        [{min: 27, max: 30}, ['25', '25']],
    ])('open_givenLevels%jOutsideTheSeason_prefillsTheNearestOnes', (levels, expected) => {
        // Act
        open({levels});

        // Assert
        expect(['level_min', 'level_max'].map(field => document.querySelector(`[name="${field}"]`).value)).toEqual(expected);
    });

    it.each([
        ['a new assignment with one lineup', null, null, false, ''],
        ['a new assignment with several lineups', null, null, true, 7],
        ['an assignment of the only lineup', 3, 7, false, 7],
        ['an assignment of the team with several lineups', 3, null, true, ''],
    ])('open_given%s_choosesWhoRunsItInAdvance', (description, assignedRouteId, lineupId, hasLineupChoice, expected) => {
        // Act
        open({assignedRouteId}, {
            hasLineupChoice,
            assignedRoutes: [{id: 3, lineupId, levels: {min: 2, max: 10}, publicKey: 'old', title: 'Old'}],
        });
        $('form').trigger('submit');

        // Assert
        expect(document.querySelector('.team_assign_scope').hidden).toBe(false);
        expect(ajax.mock.calls[0][0].data.team_lineup_id).toBe(expected);
    });

    it('open_givenNoLineup_hidesTheScopeAndAssignsForTheTeam', () => {
        // Act
        open({}, {lineup: null, hasLineupChoice: false});
        $('form').trigger('submit');

        // Assert
        expect(document.querySelector('.team_assign_scope').hidden).toBe(true);
        expect(ajax.mock.calls[0][0].data.team_lineup_id).toBe('');
    });

    it('scope_givenTheWholeTeamIsChosen_showsWhatChangesForIt', () => {
        // Arrange
        open();

        // Act
        $('#team_assign_scope_team').prop('checked', true).trigger('change');

        // Assert
        expect(impact()).toEqual(['js.team_assign_shortens|Old|+2 – +5, +10']);
    });

    it.each([
        ['level_min', '12', ['12', '12']],
        ['level_max', '4', ['4', '4']],
        ['level_max', '12', ['6', '12']],
    ])('%s_givenLevel%s_keepsTheRangeInOrder', (name, level, expected) => {
        // Arrange
        open();

        // Act
        $(`[name="${name}"]`).val(level).trigger('change');

        // Assert
        expect(['level_min', 'level_max'].map(field => document.querySelector(`[name="${field}"]`).value)).toEqual(expected);
    });

    it('save_givenANewAssignment_postsItAndReportsTheChange', () => {
        // Arrange
        open();

        // Act
        $('form').trigger('submit');
        const request = ajax.mock.calls[0][0];
        const changesBeforeTheAnswer = onChanged.mock.calls.length;
        request.success();

        // Assert
        expect(request.url).toBe(URL);
        expect(request.data).toEqual({
            dungeon_route: 'new',
            team_lineup_id: 7,
            level_min: 6,
            level_max: 9,
            seen_assigned_routes: [{id: 3, level_min: 2, level_max: 10}],
        });
        expect(changesBeforeTheAnswer).toBe(0);
        expect(onChanged).toHaveBeenCalledTimes(1);
        expect(modal.hide).toHaveBeenCalledTimes(1);
        expect(shownTexts(notifications, 'success')).toEqual(['js.team_assign_saved']);
    });

    it('save_givenNothingAssignedYet_stillTellsThatNothingWasThere', () => {
        // Arrange
        open({}, {assignedRoutes: []});

        // Act
        $('form').trigger('submit');

        // Assert
        expect($.param(ajax.mock.calls[0][0].data)).toContain('seen_assigned_routes=');
    });

    it('save_givenAnExistingAssignment_changesOrRemovesThatOne', () => {
        // Arrange
        open({publicKey: 'old', assignedRouteId: 3, levels: {min: 2, max: 10}});

        // Act
        const isForTeam = document.querySelector('#team_assign_scope_team').checked;
        $('form').trigger('submit');
        $('.team_assign_remove').trigger('click');

        // Assert
        expect(isForTeam).toBe(true);
        expect(ajax.mock.calls.map(([request]) => [request.url, request.data._method])).toEqual([[`${URL}/3`, 'PUT'], [`${URL}/3`, 'DELETE']]);
    });

    it.each([
        [409, {message: 'Somebody was first'}, 'Somebody was first', false],
        [404, {message: 'No query results for model'}, 'js.team_assign_gone', false],
        [422, {message: 'Invalid', errors: {level_min: ['Too low'], level_max: ['Too high']}}, 'Too low Too high', true],
        [500, undefined, 'js.ajax_error_default', true],
    ])('save_givenStatus%i_showsTheMessageAndOffersAReloadWhenThatHelps', (status, responseJSON, expected, isReloadHidden) => {
        // Arrange
        open();
        $('form').trigger('submit');

        // Act
        ajax.mock.calls[0][0].error({status, responseJSON});

        // Assert
        expect(document.querySelector('.team_assign_error').hidden).toBe(false);
        expect(document.querySelector('.team_assign_error_text').textContent).toBe(expected);
        expect(document.querySelector('.team_assign_reload').hidden).toBe(isReloadHidden);
        expect(modal.hide).not.toHaveBeenCalled();
        expect(onChanged).not.toHaveBeenCalled();
    });

    it('reload_givenAConflict_closesAndLoadsWhatIsThereNow', () => {
        // Arrange
        open();
        $('form').trigger('submit');
        ajax.mock.calls[0][0].error({status: 409, responseJSON: {message: 'Somebody was first'}});

        // Act
        $('.team_assign_reload').trigger('click');

        // Assert
        expect(modal.hide).toHaveBeenCalledTimes(1);
        expect(onChanged).toHaveBeenCalledTimes(1);
    });

    it('hidden_givenTheDialogCloses_tellsThePage', () => {
        // Arrange
        open();

        // Act
        $('#dialog').trigger('hidden.bs.modal');

        // Assert
        expect(onHidden).toHaveBeenCalledTimes(1);
    });
});
