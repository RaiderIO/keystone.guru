import type {Api} from 'datatables.net';
import {ajaxRequest} from '../../../ajaxrequest.ts';
import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {initDataTable} from '../../datatable.ts';
import {InlineCode} from '../../inlinecode.ts';
import {guardedAjaxClick, showSuccessNotification} from '../../layouts/app.ts';

interface PatreonBenefit {
    id: number;
}

interface Role {
    name: string;
    display_name: string;
}

interface UserRow {
    created_at: string;
    role_names: string[];
    patreon_user_link: {patreon_benefits: PatreonBenefit[]} | null;
}

/** Bootstrap triggers its events through jQuery, with the button that opened the modal as the relatedTarget. */
type ShowModalEvent = JQuery.TriggeredEvent & {relatedTarget?: HTMLElement};

export interface AdminUserListOptions {
    tableSelector: string;
    listUrl: string;
    /** With :id in place of the user's id, as is roleUrl. */
    benefitsUrl: string;
    roleUrl: string;
    ipAddressesModalSelector: string;
    ipAddressesTextareaSelector: string;
    grantAllBenefitsModalSelector: string;
    grantAllBenefitsFormSelector: string;
    grantAllBenefitsUserNameSelector: string;
    grantAllBenefitsReasonSelector: string;
    patreonBenefits: PatreonBenefit[];
    roles: Role[];
    /** The role every user keeps. */
    userRoleName: string;
}

export class AdminUserList extends InlineCode {
    declare options: AdminUserListOptions;

    activate() {
        super.activate();

        this._initModals();
        this._initTable();
    }

    /**
     * Both modals are filled from the button in the user's row that opens them.
     */
    _initModals() {
        $(this.options.ipAddressesModalSelector).on('show.bs.modal', (event: ShowModalEvent) => {
            let ipAddresses = $(event.relatedTarget!).data('ip-addresses').replaceAll(',', '\n');

            $(this.options.ipAddressesTextareaSelector).val(ipAddresses);
        });

        // The grant is a POST carrying a required reason, so it cannot be a plain link
        $(this.options.grantAllBenefitsModalSelector).on('show.bs.modal', (event: ShowModalEvent) => {
            let $button = $(event.relatedTarget!);

            $(this.options.grantAllBenefitsFormSelector).attr('action', `/admin/user/${$button.data('user-id')}/grantAllBenefits`);
            $(this.options.grantAllBenefitsUserNameSelector).text($button.data('user-name'));
            $(this.options.grantAllBenefitsReasonSelector).val('');
        });
    }

    _initTable() {
        let self = this;

        initDataTable(this.options.tableSelector, {
            ajax: {
                url: this.options.listUrl
            },
            drawCallback: function () {
                self._onTableDrawn(this.api());
            },
            columns: [
                {
                    title: lang.get('js.id_label'),
                    data: 'id',
                    name: 'id'
                },
                {
                    title: lang.get('js.name_label'),
                    data: 'name',
                    name: 'name',
                    render: (name: string) => Handlebars.escapeExpression(name)
                },
                {
                    title: lang.get('js.email_label'),
                    data: 'email',
                    name: 'email',
                    render: (email: string) => Handlebars.escapeExpression(email)
                },
                {
                    title: lang.get('js.route_count_label'),
                    data: 'routes',
                    name: 'routes',
                    searchable: false
                },
                {
                    title: lang.get('js.roles_label'),
                    data: 'roles_string',
                    name: 'roles_string',
                    searchable: false
                },
                {
                    title: lang.get('js.registered_label'),
                    data: 'created_at',
                    name: 'created_at',
                    searchable: false,
                    render: (createdAt: string) => this._formatDate(new Date(createdAt))
                },
                {
                    title: lang.get('js.actions_label'),
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    render: (id: number, type: string, row: UserRow) => this._renderActions(row)
                },
                {
                    title: lang.get('js.patreon_label'),
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    render: (id: number, type: string, row: UserRow) => this._renderPatreonBenefits(row)
                },
            ],
            language: {
                emptyTable: lang.get('js.datatable_no_users_in_table')
            }
        });
    }

    /**
     * Every draw makes the buttons and selects in the rows anew.
     */
    _onTableDrawn(api: Api) {
        let self = this;

        refreshSelectPickers();

        $('.user_toggle_role').on('click', function (event) {
            event.preventDefault();
            self._toggleRole($(this), api);
        });

        $('select.patreon_benefits').on('change', function () {
            let $select = $(this);

            ajaxRequest({
                type: 'PUT',
                url: self.options.benefitsUrl.replace(':id', $select.data('userid')),
                data: {
                    patreonBenefits: $select.val()
                },
                dataType: 'json',
                success: function () {
                    showSuccessNotification(lang.get('js.updated_patreon_benefits_successfully_label'));
                }
            });
        });
    }

    _toggleRole($button: JQuery, api: Api) {
        let role = this.options.roles.find(role => role.name === $button.data('role'))!;

        guardedAjaxClick($button, {
            type: 'POST',
            url: this.options.roleUrl.replace(':id', $button.data('user-id')),
            data: {
                role: role.name,
                grant: $button.data('grant')
            },
            dataType: 'json',
            success: (json: {has_role: boolean}) => {
                let key = role.name === this.options.userRoleName ? 'js.user_role_reset_label' :
                    (json.has_role ? 'js.user_role_granted_label' : 'js.user_role_removed_label');

                // The notification renders its text as HTML
                showSuccessNotification(lang.get(key, {
                    user: Handlebars.escapeExpression($button.attr('data-user-name')!),
                    role: Handlebars.escapeExpression(role.display_name)
                }));

                // Keeps the current page instead of jumping back to the first one
                api.ajax.reload(undefined, false);
            }
        });
    }

    _formatDate(date: Date): string {
        let pad = (value: number) => String(value).padStart(2, '0');

        return `${date.getFullYear()}/${pad(date.getMonth() + 1)}/${pad(date.getDate())}`
            + ` ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
    }

    _renderActions(user: UserRow): string {
        return Handlebars.templates['admin_users_table_row_actions']({
            ...getHandlebarsDefaultVariables(),
            user: user,
            roles: this.options.roles.map(role => ({
                ...role,
                removable: role.name !== this.options.userRoleName && user.role_names.includes(role.name)
            }))
        });
    }

    _renderPatreonBenefits(user: UserRow): string {
        if (user.patreon_user_link === null) {
            return '';
        }

        let selectedIds = user.patreon_user_link.patreon_benefits.map(benefit => benefit.id);

        return Handlebars.templates['admin_users_table_row_patreon']({
            ...getHandlebarsDefaultVariables(),
            ...user,
            paidtiers: this.options.patreonBenefits.map(benefit => ({...benefit, selected: selectedIds.includes(benefit.id)}))
        });
    }
}
