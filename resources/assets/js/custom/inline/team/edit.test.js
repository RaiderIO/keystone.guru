// `_renderName` is called via the prototype without constructing an instance (which would need jQuery/DataTables).
import {installFakeNoty, shownTexts} from '../../../test/noty.js';
import {TeamEdit} from './edit.ts';
import {DrawerDialog} from '../common/drawer/drawerdialog.ts';

globalThis.Handlebars = require('handlebars');

describe('TeamEdit._renderName', () => {
    it('_renderName_givenNameContainingMarkup_returnsNameEscaped', () => {
        // Arrange
        const name = '<img src=x onerror=alert(1)>';

        // Act
        const result = TeamEdit.prototype._renderName(name, 'display', {name}, null);

        // Assert: the cell must render the name as text, so parsing the output creates no element.
        const cell = document.createElement('td');
        cell.innerHTML = result;
        expect(cell.children.length).toBe(0);
        expect(cell.textContent).toBe(name);
    });

    it('_renderName_givenPlainName_returnsNameUnchanged', () => {
        // Arrange
        const name = 'Wotuu';

        // Act
        const result = TeamEdit.prototype._renderName(name, 'display', {name}, null);

        // Assert
        expect(result).toBe('Wotuu');
    });
});

describe('TeamEdit._configureRouteTables', () => {
    let previousInlineManager;

    beforeEach(() => {
        previousInlineManager = globalThis._inlineManager;
    });

    afterEach(() => {
        globalThis._inlineManager = previousInlineManager;
    });

    /**
     * @returns {{getTableView: Function, tableView: Object}}
     */
    function buildRoutesTable() {
        const tableView = {setIsUserModerator: vi.fn(), setCanRemoveOwnRoutes: vi.fn()};

        return {getTableView: () => tableView, tableView};
    }

    it('_configureRouteTables_givenASingleRoutesTable_configuresIt', () => {
        // Arrange - the inline manager answers a lone instance, not an array, for a single table
        const routesTable = buildRoutesTable();
        globalThis._inlineManager = {getInlineCode: () => routesTable};
        const context = Object.assign(Object.create(TeamEdit.prototype), {
            options: {userIsModerator: false, userCanRemoveOwnRoute: true},
        });

        // Act
        const configure = () => TeamEdit.prototype._configureRouteTables.call(context);

        // Assert
        expect(configure).not.toThrow();
        expect(routesTable.tableView.setIsUserModerator).toHaveBeenCalledExactlyOnceWith(false);
        expect(routesTable.tableView.setCanRemoveOwnRoutes).toHaveBeenCalledExactlyOnceWith(true);
    });

    it('_configureRouteTables_givenSeveralRoutesTables_configuresEach', () => {
        // Arrange
        const routesTables = [buildRoutesTable(), buildRoutesTable()];
        globalThis._inlineManager = {getInlineCode: () => routesTables};
        const context = Object.assign(Object.create(TeamEdit.prototype), {
            options: {userIsModerator: true, userCanRemoveOwnRoute: true},
        });

        // Act
        TeamEdit.prototype._configureRouteTables.call(context);

        // Assert
        for (const routesTable of routesTables) {
            expect(routesTable.tableView.setIsUserModerator).toHaveBeenCalledExactlyOnceWith(true);
        }
    });
});

describe('TeamEdit route picker host', () => {
    const jQuery = require('jquery');

    /**
     * A `this` for TeamEdit prototype methods: a stub picker and a real jQuery, no DataTables.
     * @returns {Object}
     */
    function buildContext() {
        return Object.assign(Object.create(TeamEdit.prototype), {
            options: {removeRouteUrl: '/ajax/team/team123/route/:publicKey', dungeonrouteFilterSelector: '#dungeonroute_filter', overviewInlineId: 'overview', runSheetInlineId: 'runsheet'},
            _routePicker: {setExistingPublicKeys: vi.fn(), reload: vi.fn()},
        });
    }

    let previousGlobals;
    let notifications;
    let overview;
    let runSheet;

    beforeEach(() => {
        previousGlobals = {
            $:              globalThis.$,
            Noty:           globalThis.Noty,
            lang:           globalThis.lang,
            _inlineManager: globalThis._inlineManager,
        };
        globalThis.$ = jQuery;
        overview = {reload: vi.fn()};
        runSheet = {reload: vi.fn()};
        globalThis._inlineManager = {getInlineCodeById: id => ({overview, runsheet: runSheet})[id] ?? null};
        notifications = installFakeNoty();
        globalThis.lang = {get: (key, replacements) => replacements ? `${key}:${replacements.count}` : key};
    });

    afterEach(() => {
        vi.restoreAllMocks();
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
    });

    it('_activateRoutePicker_givenTheDrawerOpensAgain_clearsWhatWasAddedAndReloads', () => {
        // Arrange - a real DrawerDialog, so the host's reload hangs off the drawer's own lifecycle
        document.body.innerHTML = '<div id="drawer"></div><button id="drawer_add"></button><div id="drawer_status"></div>';
        const context = buildContext();
        const dialog = new DrawerDialog({
            drawerSelector: '#drawer',
            openButtonSelector: null,
            confirmButtonSelector: '#drawer_add',
            statusSelector: '#drawer_status',
        });
        dialog.activate();
        const picker = {
            options: {drawerSelector: '#drawer'},
            dialog,
            onConfirmed: vi.fn(),
            setExistingPublicKeys: vi.fn(),
            reload: vi.fn(),
        };
        context._routePicker = picker;
        TeamEdit.prototype._activateRoutePicker.call(context, picker);

        // Act
        jQuery('#drawer').trigger('show.bs.offcanvas');
        const reloadsAfterFirstOpen = picker.reload.mock.calls.length;
        jQuery('#drawer').trigger('show.bs.offcanvas');

        // Assert
        expect(reloadsAfterFirstOpen).toBe(0);
        expect(picker.setExistingPublicKeys).toHaveBeenCalledWith([]);
        expect(picker.reload).toHaveBeenCalledTimes(1);
    });

    it('_activateRoutePicker_givenThePickerConfirms_handsTheResultToTheHost', () => {
        // Arrange
        const context = buildContext();
        context._onRoutesAdded = vi.fn();
        const confirmedCallbacks = [];
        const picker = {dialog: {onShow: vi.fn()}, onConfirmed: (callback) => confirmedCallbacks.push(callback)};
        const result = {publicKeys: ['a'], response: {public_keys: ['a']}};
        TeamEdit.prototype._activateRoutePicker.call(context, picker);

        // Act
        confirmedCallbacks.forEach((callback) => callback(result));

        // Assert
        expect(context._onRoutesAdded).toHaveBeenCalledExactlyOnceWith(result);
    });

    it('_onRoutesAdded_givenAResponseListingTheAddedRoutes_offersUndoForOnlyThoseRoutes', () => {
        // Arrange
        const context = buildContext();
        context._undoAddRoutes = vi.fn();

        // Act
        TeamEdit.prototype._onRoutesAdded.call(context, {publicKeys: ['a', 'b'], response: {public_keys: ['b']}});

        // Assert
        expect(shownTexts(notifications, 'success')).toEqual(['js.team_add_route_successful']);
        const undoButton = notifications[0].buttons[0];
        undoButton.callback({close: vi.fn()});
        expect(context._undoAddRoutes).toHaveBeenCalledWith(['b']);
    });

    it('_onRoutesAdded_givenNothingWasNewlyAdded_showsNoUndo', () => {
        // Arrange
        const context = buildContext();
        const filterClicked = vi.fn();
        document.body.innerHTML = '<button id="dungeonroute_filter"></button>';
        jQuery('#dungeonroute_filter').on('click', filterClicked);

        // Act
        TeamEdit.prototype._onRoutesAdded.call(context, {publicKeys: ['a'], response: {public_keys: []}});

        // Assert
        expect(notifications).toEqual([]);
        expect(filterClicked).toHaveBeenCalledTimes(1);
        expect(overview.reload).toHaveBeenCalledTimes(1);
        expect(runSheet.reload).toHaveBeenCalledTimes(1);
    });

    it('_onRoutesAdded_givenAResponseWithoutTheAddedRoutes_offersUndoForEveryPickedRoute', () => {
        // Arrange
        const context = buildContext();
        context._undoAddRoutes = vi.fn();

        // Act - the routes are added, then the toast's undo button is clicked
        TeamEdit.prototype._onRoutesAdded.call(context, {publicKeys: ['a', 'b'], response: undefined});
        notifications[0]?.buttons[0].callback({close: vi.fn()});

        // Assert
        expect(shownTexts(notifications, 'success')).toEqual(['js.team_add_routes_successful:2']);
        expect(context._undoAddRoutes).toHaveBeenCalledExactlyOnceWith(['a', 'b']);
    });

    it.each([
        [['b'], 'warning', 'js.team_add_routes_successful:2<br>js.team_add_routes_unpublished_one:1'],
        [['a', 'b'], 'warning', 'js.team_add_routes_successful:2<br>js.team_add_routes_unpublished_many:2'],
        [[], 'success', 'js.team_add_routes_successful:2'],
    ])('_onRoutesAdded_givenUnpublishedRoutes%j_showsA%sSayingHowManyTheTeamCannotSee', (unpublishedPublicKeys, expectedType, expectedText) => {
        // Arrange - nothing beyond the translation stub

        // Act
        TeamEdit.prototype._onRoutesAdded.call(buildContext(), {
            publicKeys: ['a', 'b'],
            response: {public_keys: ['a', 'b'], unpublished_public_keys: unpublishedPublicKeys},
        });

        // Assert
        expect(notifications).toHaveLength(1);
        expect(shownTexts(notifications, expectedType)).toEqual([expectedText]);
        expect(notifications[0].buttons[0].text).toBe('js.team_add_routes_undo_label');
    });

    it('_getRoutesAddedText_givenSeveralRoutes_returnsTheCountedText', () => {
        // Arrange - nothing beyond the translation stub

        // Act
        const result = TeamEdit.prototype._getRoutesAddedText.call(buildContext(), 3);

        // Assert
        expect(result).toBe('js.team_add_routes_successful:3');
    });

    it('_undoAddRoutes_givenEveryRemoveSucceeds_removesEachRouteAndRefreshesTheTable', () => {
        // Arrange
        const context = buildContext();
        const filterClicked = vi.fn();
        document.body.innerHTML = '<button id="dungeonroute_filter"></button>';
        jQuery('#dungeonroute_filter').on('click', filterClicked);
        const ajax = vi.spyOn(jQuery, 'ajax').mockImplementation(() => jQuery.Deferred().resolve().promise());

        // Act
        TeamEdit.prototype._undoAddRoutes.call(context, ['a', 'b']);

        // Assert
        expect(ajax.mock.calls.map(call => call[0].url)).toEqual(['/ajax/team/team123/route/a', '/ajax/team/team123/route/b']);
        expect(ajax.mock.calls.every(call => call[0].data._method === 'DELETE')).toBe(true);
        expect(shownTexts(notifications, 'info')).toEqual(['js.team_add_routes_undone']);
        expect(filterClicked).toHaveBeenCalledTimes(1);
        expect(overview.reload).toHaveBeenCalledTimes(1);
        expect(runSheet.reload).toHaveBeenCalledTimes(1);
    });

    it('_undoAddRoutes_givenARemoveFails_reportsIt', () => {
        // Arrange
        const context = buildContext();
        const filterClicked = vi.fn();
        document.body.innerHTML = '<button id="dungeonroute_filter"></button>';
        jQuery('#dungeonroute_filter').on('click', filterClicked);
        let call = 0;
        vi.spyOn(jQuery, 'ajax').mockImplementation(() => (call++ === 0 ?
            jQuery.Deferred().reject().promise() : jQuery.Deferred().resolve().promise()));

        // Act
        TeamEdit.prototype._undoAddRoutes.call(context, ['a', 'b']);

        // Assert
        expect(shownTexts(notifications, 'error')).toEqual(['js.team_add_routes_undo_failed']);
        expect(shownTexts(notifications, 'info')).toEqual([]);
        expect(filterClicked).toHaveBeenCalledTimes(1);
    });
});

describe('TeamEdit destructive confirms', () => {
    const DANGER_BUTTONS = {yesClass: 'btn btn-danger me-1', cancelClass: 'btn btn-secondary'};
    let previousNoty;
    let previousLang;
    let notifications;

    /**
     * @returns {Object} The confirm shown, in the shape of showConfirmYesCancel's text and options.
     */
    function shownConfirm() {
        expect(notifications).toHaveLength(1);
        const [yes, cancel] = notifications[0].buttons;

        return {text: notifications[0].text, type: notifications[0].type, yesLabel: yes.text, yesClass: yes.classes, cancelClass: cancel.classes};
    }

    function clickYes() {
        notifications[0].buttons[0].callback({close: vi.fn()});
    }

    /**
     * @param {Array} members
     * @returns {Object}
     */
    function buildContext(members) {
        return Object.assign(Object.create(TeamEdit.prototype), {
            options: {data: members, removalImpactUrl: '/ajax/team/team123/member/:id/removalimpact'},
            _removeUserFromTeam: vi.fn(),
        });
    }

    beforeEach(() => {
        previousNoty    = globalThis.Noty;
        previousLang    = globalThis.lang;
        notifications   = installFakeNoty();
        globalThis.lang = {get: (key) => key};
    });

    afterEach(() => {
        globalThis.Noty = previousNoty;
        globalThis.lang = previousLang;
    });

    it('_confirmDeleteTeam_givenCall_asksWithADangerButtonNamingTheDeletion', () => {
        // Arrange
        const context = buildContext([{user_id: 1}, {user_id: 2}]);

        // Act
        TeamEdit.prototype._confirmDeleteTeam.call(context);

        // Assert
        expect(shownConfirm()).toEqual({
            text:     'js.delete_team_confirm_label',
            type:     'error',
            yesLabel: 'js.delete_team_confirm_yes',
            ...DANGER_BUTTONS,
        });
    });

    it('_confirmDeleteTeam_givenConfirmed_submitsTheDetailsFormAsADelete', () => {
        // Arrange
        const jQuery = require('jquery');
        const previousJquery = globalThis.$;
        globalThis.$ = jQuery;
        document.body.innerHTML = `
            <form id="team_details_form"><input type="hidden" id="team_details_method" name="_method" value="PATCH"></form>`;
        const submittedMethods = [];
        jQuery('#team_details_form').on('submit', (event) => {
            submittedMethods.push(jQuery('#team_details_method').val());
            event.preventDefault();
        });
        const context = Object.assign(Object.create(TeamEdit.prototype), {
            options: {detailsFormSelector: '#team_details_form', detailsMethodInputSelector: '#team_details_method'},
        });

        try {
            // Act
            TeamEdit.prototype._confirmDeleteTeam.call(context);
            clickYes();

            // Assert
            expect(submittedMethods).toEqual(['DELETE']);
        } finally {
            globalThis.$ = previousJquery;
            document.body.innerHTML = '';
        }
    });

    /**
     * Runs the callback with a real jQuery whose removal impact request answers with the given impact.
     * @param {Object} impact
     * @param {Function} callback Receives the settings of every request made so far.
     */
    function withRemovalImpact(impact, callback) {
        const jQuery = require('jquery');
        const previousJquery = globalThis.$;
        const requests = [];
        globalThis.$ = jQuery;
        globalThis.lang = {get: (key, replacements) => replacements ? `${key}:${Object.values(replacements).join(',')}` : key};
        const ajax = vi.spyOn(jQuery, 'ajax').mockImplementation((settings) => {
            requests.push(settings);
            settings.success(impact);

            return jQuery.Deferred().resolve().promise();
        });

        try {
            callback(requests);
        } finally {
            ajax.mockRestore();
            globalThis.$ = previousJquery;
        }
    }

    it('_confirmRemoveMember_givenConfirmed_namesTheRoutesThatLeaveAndRemovesTheMemberBehindADangerButton', () => {
        // Arrange - a name is another user's text, and the dialog renders HTML
        const context = buildContext([{user_id: 1, name: 'Oda'}, {user_id: 2, name: '<b>Pim</b>'}]);

        withRemovalImpact({route_count: 3, new_admin_name: null, disbands_team: false}, (requests) => {
            // Act
            TeamEdit.prototype._confirmRemoveMember.call(context, 2);
            clickYes();

            // Assert
            expect(requests.map(request => `${request.type} ${request.url}`)).toEqual(['GET /ajax/team/team123/member/2/removalimpact']);
            expect(shownConfirm()).toEqual({
                text:     'js.remove_member_confirm_label:&lt;b&gt;Pim&lt;/b&gt;<br><br>js.remove_member_routes_many:3',
                type:     'error',
                yesLabel: 'js.remove_member_confirm_yes',
                ...DANGER_BUTTONS,
            });
            expect(context._removeUserFromTeam).toHaveBeenCalledExactlyOnceWith(2);
        });
    });

    it.each([
        [
            'NoRoutes', {route_count: 0, new_admin_name: null, disbands_team: false},
            'js.leave_team_confirm_label', 'js.leave_team_confirm_yes',
        ],
        [
            'OneRoute', {route_count: 1, new_admin_name: null, disbands_team: false},
            'js.leave_team_confirm_label<br><br>js.leave_team_routes_one:1', 'js.leave_team_confirm_yes',
        ],
        [
            'ASuccessor', {route_count: 2, new_admin_name: '<i>Oda</i>', disbands_team: false},
            'js.leave_team_confirm_label<br><br>js.leave_team_routes_many:2<br><br>js.team_new_admin:&lt;i&gt;Oda&lt;/i&gt;', 'js.leave_team_confirm_yes',
        ],
        [
            'NoOtherMembers', {route_count: 0, new_admin_name: null, disbands_team: true},
            'js.leave_team_disband_confirm_label', 'js.leave_team_disband_confirm_yes',
        ],
    ])('_confirmLeaveTeam_given%s_namesWhatLeavingDoesOnADangerButton', (name, impact, expectedText, expectedYesLabel) => {
        // Arrange
        const context = buildContext([{user_id: 1, name: 'Pim'}]);

        withRemovalImpact(impact, () => {
            // Act
            TeamEdit.prototype._confirmLeaveTeam.call(context, 1);
            clickYes();

            // Assert
            expect(shownConfirm()).toEqual({
                text:     expectedText,
                type:     'error',
                yesLabel: expectedYesLabel,
                ...DANGER_BUTTONS,
            });
            expect(context._removeUserFromTeam).toHaveBeenCalledExactlyOnceWith(1);
        });
    });
});

describe('TeamEdit tabs', () => {
    const jQuery = require('jquery');

    let previousJquery;

    beforeEach(() => {
        previousJquery = globalThis.$;
        globalThis.$ = jQuery;
        document.body.innerHTML = `
            <ul id="team_tabs"><li><a id="routes_tab" href="#routes">Routes <span class="count">2</span></a></li><li><a id="members_tab" href="#members"></a></li></ul>
            <button id="dungeonroute_filter"></button>
            <div id="no_routes"></div>
            <div id="all_routes" hidden><table id="routes_table"></table></div>`;
        document.querySelectorAll('#team_tabs a').forEach(tab => {
            tab.scrollIntoView = vi.fn();
        });
    });

    afterEach(() => {
        delete jQuery.fn.dataTable;
        delete jQuery.fn.DataTable;
        globalThis.$ = previousJquery;
        document.body.innerHTML = '';
        history.replaceState(undefined, undefined, ' ');
    });

    /**
     * @returns {Object}
     */
    function buildContext() {
        return Object.assign(Object.create(TeamEdit.prototype), {
            options: {
                tabsSelector: '#team_tabs',
                routesTabSelector: '#routes_tab',
                routesTableSelector: '#routes_table',
                routeCountSelector: '#routes_tab .count',
                allRoutesSelector: '#all_routes',
                noRoutesSelector: '#no_routes',
                dungeonrouteFilterSelector: '#dungeonroute_filter',
            },
        });
    }

    it.each([
        ['routes', 1],
        ['members', 0],
    ])('_bindTabs_givenTheTab_%s_isShownByTheKeyboard_putsItInTheAddress', (tab, expectedRefreshes) => {
        // Arrange - Bootstrap's arrow keys show a tab without clicking it
        const adjust = vi.fn();
        jQuery.fn.dataTable = {tables: () => ({columns: {adjust}})};
        const filterClicked = vi.fn();
        jQuery('#dungeonroute_filter').on('click', filterClicked);
        TeamEdit.prototype._bindTabs.call(buildContext());

        // Act
        jQuery(`#${tab}_tab`).trigger('shown.bs.tab');

        // Assert
        expect(window.location.hash).toBe(`#${tab}`);
        expect(filterClicked).toHaveBeenCalledTimes(expectedRefreshes);
        expect(adjust).toHaveBeenCalledTimes(1);
    });

    it('_bindRouteCount_givenAFilteredTable_showsTheNumberOfRoutesOfTheTeam', () => {
        // Arrange
        let response;
        jQuery.fn.DataTable = () => ({
            ajax: {json: () => response},
            page: {info: () => ({recordsTotal: 1})},
            columns: {adjust: vi.fn()},
        });
        TeamEdit.prototype._bindRouteCount.call(buildContext());

        // Act
        const shown = [undefined, {teamRouteCount: 5}, {teamRouteCount: 0}].map(json => {
            response = json;
            jQuery('#routes_table').trigger('draw.dt');

            return document.querySelector('.count').textContent;
        });

        // Assert
        expect(shown).toEqual(['2', '5', '0']);
    });

    it('_bindRouteCount_givenTheFirstRouteIsAddedAndTheLastOneRemoved_showsTheTableOnlyInBetween', () => {
        // Arrange
        let teamRouteCount = 0;
        const adjust = vi.fn();
        jQuery.fn.DataTable = () => ({
            ajax: {json: () => ({teamRouteCount})},
            page: {info: () => ({recordsTotal: 0})},
            columns: {adjust},
        });
        const isHidden = () => ['no_routes', 'all_routes'].map(id => document.getElementById(id).hidden);
        TeamEdit.prototype._bindRouteCount.call(buildContext());

        // Act
        const shown = [0, 2, 3, 0].map(count => {
            teamRouteCount = count;
            jQuery('#routes_table').trigger('draw.dt');

            return isHidden();
        });

        // Assert
        expect(shown).toEqual([[false, true], [true, false], [true, false], [false, true]]);
        expect(adjust).toHaveBeenCalledTimes(1);
    });
});

describe('TeamEdit members table', () => {
    const jQuery = require('jquery');

    let previousGlobals;
    let notifications;

    /**
     * @param {Object} options
     * @returns {Object}
     */
    function buildContext(options = {}) {
        return Object.assign(Object.create(TeamEdit.prototype), {
            options: {
                changeRoleUrl: '/ajax/team/team123/changerole',
                removeMemberUrl: '/ajax/team/team123/member/:id',
                adFreeGiveawayUrl: '/ajax/team/team123/member/:id/adfree',
                refreshInviteLinkUrl: '/ajax/team/team123/refreshlink',
                inviteLinkInputSelector: '#invite_link',
                teamMembersTableSelector: '#team_members_table',
                currentUserName: 'Oda',
                data: [{user_id: 1, name: 'Oda', role: 'moderator'}, {user_id: 2, name: 'Pim', role: 'member'}],
                ...options,
            },
            _dt: null,
        });
    }

    /**
     * Fills the table the way a draw or a rebuild does: with rows that were not there when the handlers were bound.
     */
    function drawRow() {
        document.querySelector('#team_members_table').innerHTML = `
            <tbody><tr><td>
                <select class="role_selection" data-username="Pim"><option value="member"></option><option value="collaborator"></option></select>
                <a class="ad_free_giveaway_add" data-userid="2"></a>
                <a class="ad_free_giveaway_remove" data-userid="2"></a>
                <a class="remove_user_btn" data-userid="2"></a>
                <a class="leave_team_btn" data-userid="2"></a>
            </td></tr></tbody>`;
    }

    beforeEach(() => {
        previousGlobals = {
            $:                    globalThis.$,
            Noty:                 globalThis.Noty,
            lang:                 globalThis.lang,
            refreshSelectPickers: globalThis.refreshSelectPickers,
            templates:            globalThis.Handlebars.templates,
            isUserAdmin:          globalThis.isUserAdmin,
            csrfToken:            globalThis.csrfToken,
            getState:             globalThis.getState,
        };
        globalThis.$                    = jQuery;
        globalThis.lang                 = {get: (key) => key, getLocale: () => 'en_US'};
        globalThis.refreshSelectPickers = vi.fn();
        globalThis.isUserAdmin          = false;
        globalThis.csrfToken            = '';
        globalThis.getState             = () => false;
        notifications                   = installFakeNoty();
        document.body.innerHTML         = '<table id="team_members_table"></table>';
    });

    afterEach(() => {
        vi.restoreAllMocks();
        globalThis.Handlebars.templates = previousGlobals.templates;
        delete previousGlobals.templates;
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
    });

    it('_bindTeamMembersTable_givenRowsDrawnLater_savesARoleChange', () => {
        // Arrange
        const context = buildContext();
        context._changeRole = vi.fn();
        TeamEdit.prototype._bindTeamMembersTable.call(context);
        drawRow();

        // Act
        jQuery('.role_selection').val('collaborator').trigger('change');

        // Assert
        expect(context._changeRole).toHaveBeenCalledExactlyOnceWith('Pim', 'collaborator');
    });

    it.each([
        ['remove_user_btn', '_confirmRemoveMember', [2]],
        ['leave_team_btn', '_confirmLeaveTeam', [2]],
        ['ad_free_giveaway_add', '_grantAdFreeGiveaway', [2, true, expect.any(Element)]],
        ['ad_free_giveaway_remove', '_grantAdFreeGiveaway', [2, false, expect.any(Element)]],
    ])('_bindTeamMembersTable_givenRowsDrawnLater_handlesAClickOn_%s', (className, handler, expectedArguments) => {
        // Arrange
        const context = buildContext();
        context[handler] = vi.fn();
        TeamEdit.prototype._bindTeamMembersTable.call(context);
        drawRow();

        // Act
        jQuery(`.${className}`).trigger('click');

        // Assert
        expect(context[handler]).toHaveBeenCalledExactlyOnceWith(...expectedArguments);
    });

    it('_removeUserFromTeam_givenAnotherMember_refreshesTheRoutesThatLeftWithThem', () => {
        // Arrange
        const context = buildContext({currentUserId: 1, memberCountSelector: '#member_count'});
        context.refreshTeamMembersTable = vi.fn();
        context._refreshRoutesTable = vi.fn();
        const ajax = vi.spyOn(jQuery, 'ajax').mockImplementation(options => options.success());

        // Act
        TeamEdit.prototype._removeUserFromTeam.call(context, 2);

        // Assert
        expect(ajax.mock.calls[0][0]).toMatchObject({type: 'POST', url: '/ajax/team/team123/member/2', data: {_method: 'DELETE'}});
        expect(context.options.data.map(member => member.user_id)).toEqual([1]);
        expect(context._refreshRoutesTable).toHaveBeenCalledTimes(1);
    });

    it('_bindTeamMembersTable_givenADraw_stylesTheDropdownsOfTheNewRows', () => {
        // Arrange
        TeamEdit.prototype._bindTeamMembersTable.call(buildContext());

        // Act
        jQuery('#team_members_table').trigger('draw.dt');

        // Assert
        expect(globalThis.refreshSelectPickers).toHaveBeenCalledTimes(1);
    });

    it('_changeRole_givenItSaves_remembersTheRoleForTheNextRebuild', () => {
        // Arrange
        const context = buildContext();
        const ajax = vi.spyOn(jQuery, 'ajax').mockImplementation((settings) => {
            settings.success();

            return jQuery.Deferred().resolve().promise();
        });

        // Act
        TeamEdit.prototype._changeRole.call(context, 'Pim', 'collaborator');

        // Assert
        expect(ajax.mock.calls[0][0]).toMatchObject({
            type: 'PUT',
            url:  '/ajax/team/team123/changerole',
            data: {username: 'Pim', role: 'collaborator'},
        });
        expect(context.options.data.map(member => member.role)).toEqual(['moderator', 'collaborator']);
        expect(shownTexts(notifications, 'success')).toEqual(['js.change_role_success']);
    });

    it('_changeRole_givenItFails_redrawsTheRowsWithTheRoleTheMemberStillHas', () => {
        // Arrange
        const context = buildContext();
        const draw = vi.fn();
        const invalidate = vi.fn(() => ({draw}));
        context._dt = {rows: () => ({invalidate})};
        vi.spyOn(jQuery, 'ajax').mockImplementation(() => jQuery.Deferred().reject().promise());

        // Act
        TeamEdit.prototype._changeRole.call(context, 'Pim', 'collaborator');

        // Assert
        expect(context.options.data[1].role).toBe('member');
        expect(invalidate).toHaveBeenCalledTimes(1);
        expect(draw).toHaveBeenCalledExactlyOnceWith(false);
    });

    it('refreshInviteLink_givenANewLink_showsIt', () => {
        // Arrange
        document.body.innerHTML = '<input id="invite_link" value="old">';
        const ajax = vi.spyOn(jQuery, 'ajax').mockImplementation(settings => settings.success({new_invite_link: 'new'}));

        // Act
        TeamEdit.prototype.refreshInviteLink.call(buildContext());

        // Assert
        expect(ajax.mock.calls[0][0]).toMatchObject({type: 'POST', url: '/ajax/team/team123/refreshlink'});
        expect(document.querySelector('#invite_link').value).toBe('new');
        expect(shownTexts(notifications, 'info')).toEqual(['js.invite_link_refreshed']);
    });

    it.each([
        [true, 'js.ad_free_giveaway_add_failed'],
        [false, 'js.ad_free_giveaway_remove_failed'],
    ])('_grantAdFreeGiveaway_givenTheRequestFails_showsAnError (add: %s)', (add, expectedText) => {
        // Arrange - the settings run through jQuery itself, which only calls the callbacks it knows
        let openedUrl;
        class FailingXhr {
            open(type, url) {
                openedUrl = url;
            }

            setRequestHeader() {}

            getAllResponseHeaders() {
                return '';
            }

            abort() {}

            send() {
                this.status = 403;
                this.statusText = 'Forbidden';
                this.responseText = '{}';
                this.onload();
            }
        }
        const previousXhr = jQuery.ajaxSettings.xhr;
        jQuery.ajaxSettings.xhr = () => new FailingXhr();
        const trigger = document.createElement('a');

        try {
            // Act
            TeamEdit.prototype._grantAdFreeGiveaway.call(buildContext(), 2, add, trigger);

            // Assert
            expect(openedUrl).toBe('/ajax/team/team123/member/2/adfree');
            expect(shownTexts(notifications, 'error')).toEqual([expectedText]);
        } finally {
            jQuery.ajaxSettings.xhr = previousXhr;
        }
    });

    it('_renderAssignableRoles_givenARoleTheUserMayNotChange_showsThatRole', () => {
        // Arrange
        const template = vi.fn(() => 'rendered');
        globalThis.Handlebars.templates = {team_member_table_permissions_self_template: template};

        // Act
        const result = TeamEdit.prototype._renderAssignableRoles.call(buildContext(), {name: 'Oda', role: 'moderator', assignable_roles: []});

        // Assert
        expect(result).toBe('rendered');
        expect(template.mock.calls[0][0]).toMatchObject({icon: 'fa-user-cog', label: 'js.team_moderator', self: true});
    });

    it('_renderAssignableRoles_givenARoleTheUserMayChange_offersEveryAssignableRole', () => {
        // Arrange
        const template = vi.fn(() => 'rendered');
        globalThis.Handlebars.templates = {team_member_table_permissions_template: template};

        // Act
        TeamEdit.prototype._renderAssignableRoles.call(buildContext(), {name: 'Pim', role: 'member', assignable_roles: ['collaborator', 'member']});

        // Assert
        const variables = template.mock.calls[0][0];
        expect(variables).toMatchObject({username: 'Pim', role: 'member', self: false});
        expect(variables.roles.map(role => role.name)).toEqual(['collaborator', 'member']);
    });
});
