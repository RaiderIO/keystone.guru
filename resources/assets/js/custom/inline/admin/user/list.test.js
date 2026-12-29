import {AdminUserList} from './list.ts';

globalThis.$ = globalThis.jQuery = require('jquery');
const {escapeExpression} = require('handlebars');

globalThis.isUserAdmin = false;
globalThis.csrfToken = 'token';

describe('AdminUserList', () => {
    /** @type {import('vitest').Mock} */
    let dataTable;
    /** @type {import('vitest').Mock} */
    let actionsTemplate;
    /** @type {import('vitest').Mock} */
    let patreonTemplate;

    beforeEach(() => {
        dataTable = vi.fn();
        actionsTemplate = vi.fn(() => 'actions');
        patreonTemplate = vi.fn(() => 'benefits');
        $.fn.DataTable = dataTable;
        globalThis.Handlebars = {
            escapeExpression,
            templates: {
                admin_users_table_row_actions: actionsTemplate,
                admin_users_table_row_patreon: patreonTemplate,
            },
        };
        globalThis.refreshSelectPickers = vi.fn();
    });

    afterEach(() => {
        delete $.fn.DataTable;
        delete globalThis.Handlebars;
        delete globalThis.refreshSelectPickers;
        document.body.innerHTML = '';
    });

    /**
     * @param {string} title
     */
    function activateAndFindColumn(title) {
        document.body.innerHTML = '<table id="users"></table>';
        const inlineCode = new AdminUserList('id', 'admin/user/list', {
            tableSelector: '#users',
            ipAddressesModalSelector: '#ip',
            ipAddressesTextareaSelector: '#ip_text',
            grantAllBenefitsModalSelector: '#grant',
            grantAllBenefitsFormSelector: '#grant_form',
            grantAllBenefitsUserNameSelector: '#grant_name',
            grantAllBenefitsReasonSelector: '#grant_reason',
            patreonBenefits: [{id: 1}, {id: 2}],
            roles: [{name: 'admin', display_name: 'Admin'}, {name: 'user', display_name: 'User'}],
            userRoleName: 'user',
        });
        inlineCode.activate();

        return dataTable.mock.calls[0][0].columns.find(column => column.title === title);
    }

    it.each(['js.name_label', 'js.email_label'])('activate_givenHtmlIn_%s_escapesIt', title => {
        const column = activateAndFindColumn(title);

        const result = column.render('<img src=x onerror=alert(1)>');

        expect(result).toBe('&lt;img src&#x3D;x onerror&#x3D;alert(1)&gt;');
    });

    it('activate_givenRegistrationDate_padsEveryPart', () => {
        const column = activateAndFindColumn('js.registered_label');

        const result = column.render('2026-03-04T05:06:07');

        expect(result).toBe('2026/03/04 05:06:07');
    });

    it('activate_givenRolesOfTheUser_keepsTheUserRole', () => {
        const column = activateAndFindColumn('js.actions_label');

        column.render(7, 'display', {role_names: ['admin', 'user']});

        expect(actionsTemplate.mock.calls[0][0].roles.map(({name, removable}) => [name, removable])).toEqual([
            ['admin', true],
            ['user', false],
        ]);
    });

    it('activate_givenPatreonLink_selectsTheBenefitsOfTheUser', () => {
        const column = activateAndFindColumn('js.patreon_label');

        column.render(7, 'display', {patreon_user_link: {patreon_benefits: [{id: 2}]}});

        expect(patreonTemplate.mock.calls[0][0].paidtiers).toEqual([{id: 1, selected: false}, {id: 2, selected: true}]);
    });

    it('activate_givenNoPatreonLink_showsNoBenefits', () => {
        const column = activateAndFindColumn('js.patreon_label');

        const result = column.render(7, 'display', {patreon_user_link: null});

        expect(result).toBe('');
        expect(patreonTemplate).not.toHaveBeenCalled();
    });
});
