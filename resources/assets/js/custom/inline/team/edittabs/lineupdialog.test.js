import {installFakeNoty, shownTexts} from '../../../../test/noty.js';
import {LineupDialog} from './lineupdialog.ts';

const URL = '/ajax/team/abc/lineup';
const CLASSES = [
    {id: 1, key: 'death_knight', name: 'dk', specializations: [{id: 11, key: 'blood', name: 'blood', isTank: true}, {id: 12, key: 'frost', name: 'frost', isTank: false}]},
    {id: 2, key: 'mage', name: 'mage', specializations: [{id: 21, key: 'fire', name: 'fire', isTank: false}, {id: 22, key: 'arcane', name: 'arcane', isTank: false}]},
    {id: 3, key: 'druid', name: 'druid', specializations: [{id: 31, key: 'guardian', name: 'guardian', isTank: true}, {id: 32, key: 'restoration', name: 'restoration', isTank: false}]},
];
const MEMBERS = [{userId: 7, name: '<b>Oda</b>'}, {userId: 8, name: 'Pim'}];
const LINEUP = {
    id: 5,
    name: 'Our own name',
    version: 'abc',
    slots: [
        {position: 1, character_class_id: 3, character_class_specialization_id: 31, user_id: 7},
        {position: 3, character_class_id: 2, character_class_specialization_id: 22, user_id: null},
    ],
};

describe('LineupDialog', () => {
    let previousGlobals;
    let notifications;
    let modal;
    let callbacks;
    let ajax;
    let dialog;

    beforeEach(() => {
        previousGlobals = Object.fromEntries(['$', 'lang', 'bootstrap', 'Noty', 'Handlebars', 'refreshSelectPickers'].map(key => [key, globalThis[key]]));
        const jQuery = require('jquery');
        globalThis.$ = jQuery;
        globalThis.lang = {
            get: (key, replacements = {}) => key.startsWith('js.team_lineup_routes_from') || key.startsWith('js.team_lineup_created') || key.endsWith('left_out')
                ? [key, ...Object.values(replacements)].join('|') : key === 'js.team_lineup_name_of_member' ? `${replacements.member}: ${replacements.specialization}`
                : (key === 'js.team_lineup_specialization_of_class' ? `${replacements.specialization} ${replacements.class}` : key),
        };
        globalThis.Handlebars = {escapeExpression: require('handlebars').escapeExpression, templates: {composition_icon_option_template: data => `${data.css_class}|${data.name}`}};
        globalThis.refreshSelectPickers = vi.fn();
        notifications = installFakeNoty();
        modal = {show: vi.fn(), hide: vi.fn()};
        globalThis.bootstrap = {Modal: {getOrCreateInstance: () => modal}};
        const slot = position => `<fieldset data-position="${position}">
                <p id="team_lineup_error_${position}" hidden></p>
                <select data-field="class"></select><select data-field="specialization"></select><select data-field="member"></select>
            </fieldset>`;
        document.body.innerHTML = `
            <div id="dialog">
                <form>
                    <h2 id="team_lineup_modal_title"></h2>
                    ${slot(1)}
                    <button type="button" class="team_lineup_party_toggle" aria-expanded="false"></button>
                    <div id="team_lineup_party" hidden>${[2, 3, 4, 5].map(slot).join('')}</div>
                    <input name="name" maxlength="30">
                    <div class="team_lineup_routes" hidden><select name="routes_from_lineup_id"></select></div>
                    <div class="team_lineup_error" hidden></div>
                    <button type="submit" class="team_lineup_save"></button>
                </form>
            </div>`;
        ajax = vi.spyOn(jQuery, 'ajax').mockImplementation(() => undefined);
        callbacks = {onSaved: vi.fn(), onOutdated: vi.fn(), onHidden: vi.fn()};
        dialog = new LineupDialog({dialogSelector: '#dialog', lineupUrl: URL, classes: CLASSES, ...callbacks});
        dialog.activate();
    });

    afterEach(() => {
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    const field = (position, name) => document.querySelector(`[data-position="${position}"] [data-field="${name}"]`);
    const values = (position, name) => [...field(position, name).options].map(option => parseInt(option.value));
    const choose = (position, name, value) => $(field(position, name)).val(`${value}`).trigger('change');
    const name = () => document.querySelector('[name="name"]');
    const typeName = value => $(name()).val(value).trigger('input');
    const submit = () => $('#dialog form').trigger('submit');
    const slotError = position => document.querySelector(`#team_lineup_error_${position}`);
    const routesFrom = () => document.querySelector('[name="routes_from_lineup_id"]');
    const isPartyShown = () => !document.querySelector('#team_lineup_party').hidden;

    it('open_givenNoLineup_asksForTheTankOnly', () => {
        // Act
        dialog.open(null, MEMBERS);

        // Assert
        expect(document.querySelector('#team_lineup_modal_title').textContent).toBe('js.team_lineup_title_new');
        expect(isPartyShown()).toBe(false);
        expect(values(1, 'class')).toEqual([0, 1, 3]);
        expect(values(1, 'specialization')).toEqual([0, 11, 31]);
        expect(values(2, 'class')).toEqual([0, 1, 2, 3]);
        expect(values(2, 'specialization')).toEqual([0, 11, 12, 21, 22, 31, 32]);
        expect(modal.show).toHaveBeenCalledTimes(1);
    });

    it('open_givenALineup_showsWhatItHolds', () => {
        // Act
        dialog.open(LINEUP, MEMBERS);

        // Assert
        expect(document.querySelector('#team_lineup_modal_title').textContent).toBe('js.team_lineup_title_edit');
        expect(isPartyShown()).toBe(true);
        expect(['class', 'specialization', 'member'].map(key => field(1, key).value)).toEqual(['3', '31', '7']);
        expect(['class', 'specialization', 'member'].map(key => field(3, key).value)).toEqual(['2', '22', '0']);
        expect(name().value).toBe('Our own name');
    });

    it('open_givenALineupWithOnlyATank_keepsTheRestFolded', () => {
        // Act
        dialog.open({...LINEUP, slots: [LINEUP.slots[0]]}, MEMBERS);

        // Assert
        expect(isPartyShown()).toBe(false);
    });

    it('open_givenANewLineupAfterAnother_startsEmpty', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);

        // Act
        dialog.open(null, MEMBERS);

        // Assert
        expect([...document.querySelectorAll('[data-position] select')].map(select => select.value)).toEqual(Array(15).fill('0'));
        expect(name().value).toBe('');
    });

    it('open_givenClassesAndMembers_escapesNamesAndUsesTheSiteIcons', () => {
        // Act
        dialog.open(null, MEMBERS);

        // Assert
        expect(field(1, 'class').options[1].dataset.content).toBe('class_icon_deathknight|dk');
        expect(field(1, 'specialization').options[1].dataset.content).toBe('spec_icon_deathknight-blood|blood dk');
        expect(field(1, 'member').options[1].text).toBe('<b>Oda</b>');
        expect(field(1, 'member').options[1].dataset.content).toBeUndefined();
    });

    it('chooseClass_givenATankClass_choosesItsOnlyTankSpecialization', () => {
        // Arrange
        dialog.open(null, MEMBERS);

        // Act
        choose(1, 'class', 1);

        // Assert
        expect(field(1, 'specialization').value).toBe('11');
        expect(values(1, 'specialization')).toEqual([0, 11]);
        expect(globalThis.refreshSelectPickers).toHaveBeenCalledTimes(2);
    });

    it('chooseClass_givenSeveralSpecializations_dropsTheOneOfTheOtherClass', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);

        // Act
        choose(3, 'class', 3);

        // Assert
        expect(field(3, 'specialization').value).toBe('0');
        expect(values(3, 'specialization')).toEqual([0, 31, 32]);
    });

    it('chooseSpecialization_givenNoClass_choosesItsClass', () => {
        // Arrange
        dialog.open(null, MEMBERS);

        // Act
        choose(2, 'specialization', 21);

        // Assert
        expect(field(2, 'class').value).toBe('2');
        expect(field(2, 'specialization').value).toBe('21');
        expect(values(2, 'specialization')).toEqual([0, 21, 22]);
    });

    it('chooseMember_givenAMemberInASlot_leavesThemOutOfTheOtherSlotsUntilTheyAreFree', () => {
        // Arrange
        dialog.open(null, MEMBERS);

        // Act
        choose(1, 'member', 7);
        const whileTaken = [values(1, 'member'), values(2, 'member')];
        choose(1, 'member', 0);

        // Assert
        expect(whileTaken).toEqual([[0, 7, 8], [0, 8]]);
        expect(values(2, 'member')).toEqual([0, 7, 8]);
    });

    it('name_givenANewLineup_followsTheTankUntilSomebodyTypesOne', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        const names = [];

        // Act
        choose(1, 'class', 3);
        names.push(name().value);
        choose(1, 'member', 8);
        names.push(name().value);
        choose(1, 'class', 1);
        names.push(name().value);
        choose(2, 'class', 2);
        names.push(name().value);
        typeName('Mine');
        choose(1, 'member', 0);
        names.push(name().value);
        typeName('');
        choose(1, 'class', 3);
        names.push(name().value);

        // Assert
        expect(names).toEqual(['guardian druid', 'Pim: guardian druid', 'Pim: blood dk', 'Pim: blood dk', 'Mine', 'guardian druid']);
    });

    it('name_givenASuggestionThatIsTooLong_leavesTheMemberOut', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        name().maxLength = 16;

        // Act
        choose(1, 'member', 8);
        choose(1, 'class', 3);

        // Assert
        expect(name().value).toBe('guardian druid');
    });

    it('name_givenAnExistingLineup_neverChangesByItself', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);

        // Act
        choose(1, 'class', 1);
        const afterClass = name().value;
        typeName('');
        choose(1, 'member', 8);

        // Assert
        expect(afterClass).toBe('Our own name');
        expect(name().value).toBe('');
    });

    it('save_givenOnlyATank_createsTheLineup', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        choose(1, 'class', 3);

        // Act
        submit();

        // Assert
        expect(ajax).toHaveBeenCalledTimes(1);
        expect(ajax.mock.calls[0][0]).toMatchObject({type: 'POST', url: URL});
        expect(ajax.mock.calls[0][0].data).toEqual({
            routes_from_lineup_id: '',
            name: 'guardian druid',
            slots: [{position: 1, character_class_id: 3, character_class_specialization_id: 31, user_id: ''}],
        });
    });

    it.each([
        ['none', [], true, ''],
        ['one', [{id: 5, name: 'Main', routeCount: 8}], false, 5],
        ['several', [{id: 5, name: 'Main', routeCount: 8}, {id: 6, name: '<b>Alt</b>', routeCount: 1}], false, ''],
    ])('open_given%sWithRoutesToStartWith_choosesTheOnlyOneInAdvance', (description, sources, isHidden, expected) => {
        // Act
        dialog.open(null, MEMBERS, sources);
        choose(1, 'class', 3);
        submit();

        // Assert
        expect(document.querySelector('.team_lineup_routes').hidden).toBe(isHidden);
        expect([...routesFrom().options].map(option => option.textContent)).toEqual([
            'js.team_lineup_routes_from_none',
            ...['js.team_lineup_routes_from_many|Main|8', 'js.team_lineup_routes_from_one|<b>Alt</b>|1'].slice(0, sources.length),
        ]);
        expect(ajax.mock.calls[0][0].data.routes_from_lineup_id).toBe(expected);
    });

    it('open_givenALineupToEditAfterANewOne_offersNoRoutes', () => {
        // Arrange
        const sources = [{id: 5, name: 'Main', routeCount: 8}];
        dialog.open(null, MEMBERS, sources);
        const isOfferedAtFirst = !document.querySelector('.team_lineup_routes').hidden;

        // Act
        dialog.open(LINEUP, MEMBERS, sources);

        // Assert
        expect(isOfferedAtFirst).toBe(true);
        expect(document.querySelector('.team_lineup_routes').hidden).toBe(true);
    });

    it.each([
        [{copied: 8, left_out: 0}, 'js.team_lineup_created_with_routes|&lt;b&gt;Main|8'],
        [{copied: 1, left_out: 1}, 'js.team_lineup_created_with_route|&lt;b&gt;Main|1 js.team_lineup_route_left_out|1'],
        [{copied: 0, left_out: 3}, 'js.team_lineup_created_without_routes|&lt;b&gt;Main|0 js.team_lineup_routes_left_out|3'],
    ])('save_givenCopiedRoutes%j_saysWhichRoutesTheLineupRuns', (copiedRoutes, expected) => {
        // Arrange
        dialog.open(null, MEMBERS, [{id: 5, name: '<b>Main', routeCount: 8}]);
        choose(1, 'class', 3);
        submit();

        // Act
        ajax.mock.calls[0][0].success({data: LINEUP, copied_routes: copiedRoutes});

        // Assert
        expect(shownTexts(notifications, 'success')).toEqual([expected]);
    });

    it('save_givenTheRoutesAreNotWanted_createsTheLineupWithoutThem', () => {
        // Arrange
        dialog.open(null, MEMBERS, [{id: 5, name: 'Main', routeCount: 8}]);
        choose(1, 'class', 3);

        // Act
        $(routesFrom()).val('').trigger('change');
        submit();
        ajax.mock.calls[0][0].success({data: LINEUP, copied_routes: null});

        // Assert
        expect(ajax.mock.calls[0][0].data.routes_from_lineup_id).toBe('');
        expect(shownTexts(notifications, 'success')).toEqual(['js.team_lineup_created']);
    });

    it('save_givenAnExistingLineup_replacesIt', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);

        // Act
        submit();

        // Assert
        expect(ajax.mock.calls[0][0]).toMatchObject({type: 'POST', url: `${URL}/5`});
        expect(ajax.mock.calls[0][0].data).toEqual({
            _method: 'PUT',
            version: 'abc',
            name: 'Our own name',
            slots: [
                {position: 1, character_class_id: 3, character_class_specialization_id: 31, user_id: 7},
                {position: 3, character_class_id: 2, character_class_specialization_id: 22, user_id: ''},
            ],
        });
    });

    it('save_givenTheServerStoredIt_closesAndPassesTheLineupOn', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        choose(1, 'class', 3);
        submit();

        // Act
        ajax.mock.calls[0][0].success({data: LINEUP});

        // Assert
        expect(modal.hide).toHaveBeenCalledTimes(1);
        expect(callbacks.onSaved).toHaveBeenCalledWith(LINEUP, true);
        expect(shownTexts(notifications, 'success')).toEqual(['js.team_lineup_created']);
    });

    it('save_givenNoTank_saysSoAtTheTank', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        typeName('Mine');

        // Act
        submit();

        // Assert
        expect(ajax).not.toHaveBeenCalled();
        expect(slotError(1).hidden).toBe(false);
        expect(slotError(1).textContent).toBe('js.team_lineup_tank_missing');
        expect(document.activeElement).toBe(field(1, 'class'));
    });

    it('save_givenAMemberWithoutAClassInTheFoldedPart_unfoldsItAndSaysSoThere', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        choose(1, 'class', 3);
        choose(4, 'member', 8);

        // Act
        submit();

        // Assert
        expect(ajax).not.toHaveBeenCalled();
        expect(isPartyShown()).toBe(true);
        expect(slotError(4).textContent).toBe('js.team_lineup_specialization_missing');
        expect(slotError(1).hidden).toBe(true);
    });

    it('save_givenNoName_asksForOne', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);
        typeName('  ');

        // Act
        submit();

        // Assert
        expect(ajax).not.toHaveBeenCalled();
        expect(document.querySelector('.team_lineup_error').textContent).toBe('js.team_lineup_name_missing');
        expect(document.activeElement).toBe(name());
    });

    it('save_givenTheServerRefusesASlot_showsItAtThatSlot', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);
        submit();

        // Act
        ajax.mock.calls[0][0].error({status: 422, responseJSON: {errors: {'slots.1': ['Not in the team'], name: ['Too long']}}});

        // Assert
        expect(slotError(3).textContent).toBe('Not in the team');
        expect(document.querySelector('.team_lineup_error').textContent).toBe('Too long');
        expect(modal.hide).not.toHaveBeenCalled();
    });

    it('save_givenTheLineupIsGone_saysSoAndRefreshesTheList', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);
        submit();

        // Act
        ajax.mock.calls[0][0].error({status: 404, responseJSON: {message: 'No query results'}});

        // Assert
        expect(document.querySelector('.team_lineup_error').textContent).toBe('js.team_lineup_gone');
        expect(callbacks.onOutdated).toHaveBeenCalledTimes(1);
    });

    it('save_givenSomebodyElseChangedTheLineup_keepsTheDialogOpenAndRefreshesTheList', () => {
        // Arrange
        dialog.open(LINEUP, MEMBERS);
        submit();

        // Act
        const {version} = ajax.mock.calls[0][0].data;
        ajax.mock.calls[0][0].error({status: 409, responseJSON: {message: 'Somebody was first'}});

        // Assert
        expect(version).toBe('abc');
        expect(document.querySelector('.team_lineup_error').textContent).toBe('Somebody was first');
        expect(callbacks.onOutdated).toHaveBeenCalledTimes(1);
        expect(modal.hide).not.toHaveBeenCalled();
    });

    it('togglingTheParty_givenItIsFolded_unfoldsAndFoldsIt', () => {
        // Arrange
        dialog.open(null, MEMBERS);
        const toggle = document.querySelector('.team_lineup_party_toggle');

        // Act
        toggle.click();
        const afterFirst = [isPartyShown(), toggle.getAttribute('aria-expanded')];
        toggle.click();

        // Assert
        expect(afterFirst).toEqual([true, 'true']);
        expect([isPartyShown(), toggle.getAttribute('aria-expanded')]).toEqual([false, 'false']);
    });
});
