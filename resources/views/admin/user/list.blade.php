
<?php

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, PatreonBenefit> $allPatreonBenefits
 * @var Collection<int, Role>           $allRoles
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.user.list.title')])

@section('header-title')
    {{ __('view_admin.user.list.header') }}
@endsection

@section('scripts')
    @parent

    <script type="text/javascript">
        /** @type object */
        let patreonBenefits = @json($allPatreonBenefits);
        /** @type object */
        let roles = @json($allRoles);
        /** @type string */
        let userRoleName = @json(Role::ROLE_USER);

        $(function () {
            // On user_ip_addresses_modal modal show, fill it with the ip addresses
            $('#user_ip_addresses_modal').on('show.bs.modal', function (event) {
                let button = $(event.relatedTarget);
                let ipAddresses = button.data('ip-addresses').replaceAll(',', "\n");

                $('#user_ip_addresses_textarea').val(ipAddresses);
            });

            // On grant_all_benefits_modal show, point the form at the user whose row was clicked. The
            // grant is a POST carrying a required reason, so it cannot be a plain link (#4385)
            $('#grant_all_benefits_modal').on('show.bs.modal', function (event) {
                let button = $(event.relatedTarget);

                $('#grant_all_benefits_form').attr('action', `/admin/user/${button.data('user-id')}/grantAllBenefits`);
                $('#grant_all_benefits_user_name').text(button.data('user-name'));
                $('#grant_all_benefits_reason').val('');
            });

            $('#admin_user_table').DataTable({
                'processing': true,
                'serverSide': true,
                'responsive': true,
                'ajax': {
                    'url': '/ajax/admin/user'
                },
                'drawCallback': function (settings) {
                    let api = this.api();

                    refreshSelectPickers();

                    $('.user_toggle_role').unbind('click').bind('click', function (event) {
                        event.preventDefault();
                        let $this = $(this);
                        let role = _.find(roles, {name: $this.data('role')});

                        guardedAjaxClick($this, {
                            type: 'POST',
                            url: `/ajax/admin/user/${$this.data('user-id')}/role`,
                            data: {
                                role: role.name,
                                grant: $this.data('grant')
                            },
                            dataType: 'json',
                            success: function (json) {
                                let key = role.name === userRoleName ? 'js.user_role_reset_label' :
                                    (json.has_role ? 'js.user_role_granted_label' : 'js.user_role_removed_label');

                                // The notification renders its text as HTML
                                showSuccessNotification(lang.get(key, {
                                    user: Handlebars.escapeExpression($this.attr('data-user-name')),
                                    role: Handlebars.escapeExpression(role.display_name)
                                }));

                                // Keeps the current page instead of jumping back to the first one
                                api.ajax.reload(null, false);
                            }
                        });
                    });

                    // Add a new row when the button is pressed
                    $('select.patreon_benefits').bind('change', function () {
                        let $this = $(this);

                        $.ajax({
                            type: 'PUT',
                            url: `/ajax/user/${$this.data('userid')}/patreon/benefits`,
                            data: {
                                patreonBenefits: $this.val()
                            },
                            dataType: 'json',
                            success: function () {
                                showSuccessNotification(lang.get('js.updated_patreon_benefits_successfully_label'));
                            }
                        });
                    });
                },
                'lengthMenu': [25],
                'bLengthChange': false,
                // Order by affixes by default
                'order': [[0, 'asc']],
                'columns': [
                    {
                        'title': lang.get('js.id_label'),
                        'data': 'id',
                        'name': 'id'
                    },
                    {
                        'title': lang.get('js.name_label'),
                        'data': 'name',
                        'name': 'name',
                        'render': function (data, type, row, meta) {
                            return Handlebars.escapeExpression(data);
                        }
                    },
                    {
                        'title': lang.get('js.email_label'),
                        'data': 'email',
                        'name': 'email',
                        'render': function (data, type, row, meta) {
                            return Handlebars.escapeExpression(data);
                        }
                    },
                    {
                        'title': lang.get('js.route_count_label'),
                        'data': 'routes',
                        'name': 'routes',
                        'searchable': false
                    },
                    {
                        'title': lang.get('js.roles_label'),
                        'data': 'roles_string',
                        'name': 'roles_string',
                        'searchable': false
                    },
                    {
                        'title': lang.get('js.registered_label'),
                        'data': 'created_at',
                        'name': 'created_at',
                        'searchable': false,
                        'render': function (data, type, row, meta) {
                            let createdAtDate = (new Date(row.created_at));
                            return createdAtDate.getFullYear() +
                                '/' + _.padStart(createdAtDate.getMonth() + 1, 2, '0') +
                                '/' + _.padStart(createdAtDate.getDate(), 2, '0') +
                                ' ' + _.padStart(createdAtDate.getHours(), 2, '0') +
                                ':' + _.padStart(createdAtDate.getMinutes(), 2, '0') +
                                ':' + _.padStart(createdAtDate.getSeconds(), 2, '0');
                        }
                    },
                    {
                        'title': lang.get('js.actions_label'),
                        'data': 'id',
                        'name': 'id',
                        'orderable': false,
                        'searchable': false,
                        'render': function (data, type, row, meta) {
                            let template = Handlebars.templates['admin_users_table_row_actions'];

                            return template($.extend({}, getHandlebarsDefaultVariables(), {
                                user: row,
                                roles: roles.map(role => $.extend({}, role, {
                                    removable: role.name !== userRoleName && row.role_names.includes(role.name)
                                }))
                            }));
                        }
                    },
                    {
                        'title': lang.get('js.patreon_label'),
                        'data': 'id',
                        'name': 'id',
                        'orderable': false,
                        'searchable': false,
                        'render': function (data, type, row, meta) {
                            let result = '';
                            if (row.patreon_user_link !== null) {
                                let template = Handlebars.templates['admin_users_table_row_patreon'];

                                let patreonBenefitsCopy = JSON.parse(JSON.stringify(patreonBenefits));

                                for (let i = 0; i < row.patreon_user_link.patreon_benefits.length; i++) {
                                    let userPaidTier = row.patreon_user_link.patreon_benefits[i];
                                    for (let j = 0; j < patreonBenefitsCopy.length; j++) {
                                        if (patreonBenefitsCopy[j].id === userPaidTier.id) {
                                            patreonBenefitsCopy[j].selected = true;
                                        }
                                    }
                                }

                                result = template($.extend({}, getHandlebarsDefaultVariables(), row, {paidtiers: patreonBenefitsCopy}));
                            }

                            return result;
                        }
                    },
                ],
                'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                    'emptyTable': lang.get('js.datatable_no_users_in_table')
                })
            });
        });
    </script>
@endsection

@section('content')
    <table id="admin_user_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="5%">{{ __('view_admin.user.list.table_header_id') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_name') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_email') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_routes') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_roles') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_registered') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_actions') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_patreons') }}</th>
        </tr>
        </thead>
    </table>

    @component('common.general.modal', ['id' => 'user_ip_addresses_modal'])
        <h4>{{ __('view_admin.user.list.ip_addresses_header') }}</h4>
        <p>
            <a href="{{ sprintf('https://dash.cloudflare.com/%s/keystone.guru/security/waf/tools', config('keystoneguru.cloudflare.id')) }}">
                {{ __('view_admin.user.list.ip_addresses_cloudflare_link') }}
            </a>
        </p>
        <textarea id="user_ip_addresses_textarea" class="form-control w-100" rows="20"></textarea>
    @endcomponent

    @component('common.general.modal', ['id' => 'grant_all_benefits_modal'])
        <h4>{{ __('view_admin.user.list.grant_all_benefits_header') }}</h4>
        <p>
            {{ __('view_admin.user.list.grant_all_benefits_description') }}
            <strong id="grant_all_benefits_user_name"></strong>
        </p>
        <form id="grant_all_benefits_form" method="POST" action="" accept-charset="UTF-8" autocomplete="off">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="grant_all_benefits_reason">
                    {{ __('view_admin.user.list.grant_all_benefits_reason') }}
                </label>
                <input type="text" class="form-control" id="grant_all_benefits_reason" name="reason"
                       maxlength="255" required
                       placeholder="{{ __('view_admin.user.list.grant_all_benefits_reason_placeholder') }}">
            </div>
            <button type="submit" class="btn btn-primary">
                {{ __('view_admin.user.list.grant_all_benefits_submit') }}
            </button>
        </form>
    @endcomponent

@endsection
