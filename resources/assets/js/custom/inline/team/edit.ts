import {copyToClipboard, getHandlebarsDefaultVariables} from '../../util.ts';
import {VanityKeyField} from '../../vanitykeyfield.ts';
import {InlineCode} from '../inlinecode.ts';
import {guardedAjaxClick, showConfirmYesCancel, showErrorNotification, showInfoNotification, showSuccessNotification} from '../layouts/app.ts';

/**
 * @typedef {Object} TeamEditOptions
 * @property {string} routesTableInlineId
 * @property {string|null} routePickerInlineId   Null when the user may not add routes to the team.
 * @property {Object[]} data
 * @property {string} teamName
 * @property {string} teamPublicKey
 * @property {boolean} userIsModerator
 * @property {number} currentUserId
 * @property {string} currentUserName
 * @property {string} currentUserRole
 * @property {number} adFreeGiveawayLeft
 * @property {string} inviteLinkCopyButtonSelector
 * @property {string} inviteLinkInputSelector
 * @property {string} inviteLinkRefreshSelector
 * @property {string} addRouteBtnSelector
 * @property {string} deleteTeamSelector
 * @property {string} dungeonrouteFilterSelector
 * @property {string} defaultRoleSelector
 * @property {string} teamMembersTableSelector
 * @property {string} detailsMethodInputSelector
 * @property {string} detailsFormSelector
 */

/**
 * @typedef {Object} TeamRoleIcon
 * @property {string} name
 * @property {string} icon
 * @property {string} label
 */

/**
 * @property {TeamEditOptions} options
 */
export class TeamEdit extends InlineCode {

    constructor(id, bladePath, options) {
        super(id, bladePath, options);
        this._dt = null;
        /** @type {CommonDungeonRoutePicker|null} */
        this._routePicker = null;
    }

    activate() {
        super.activate();

        let self = this;

        this._configureRouteTables();

        VanityKeyField.bindAll(document.querySelector(this.options.detailsFormSelector) ?? document);

        $(this.options.inviteLinkCopyButtonSelector).unbind('click').bind('click', function () {
            copyToClipboard($(self.options.inviteLinkInputSelector).val());
        });

        // Refresh invite link
        $(this.options.inviteLinkRefreshSelector).unbind('click').bind('click', function () {
            self.refreshInviteLink();
        });

        if (this.options.routePickerInlineId) {
            this._activateRoutePicker(/** @type {CommonDungeonRoutePicker} */ (_inlineManager.getInlineCodeById(this.options.routePickerInlineId)));
        }

        $(this.options.deleteTeamSelector).unbind('click').bind('click', function (clickEvent) {
            self._confirmDeleteTeam();

            clickEvent.preventDefault();
        });

        this.refreshTeamMembersTable();

        // Fix members data table being in a separate tab ignoring width
        // https://datatables.net/examples/api/tabs_and_scrolling.html
        $('a[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            if ($(e.target).attr('href') === '#routes') {
                // Refresh the table to trigger the preview being generated properly
                $(self.options.dungeonrouteFilterSelector).trigger('click');
            }

            $.fn.dataTable.tables({visible: true, api: true}).columns.adjust();
        });

        $('select.role_selection').bind('change', function (e) {
            $.ajax({
                type: 'PUT',
                url: `/ajax/team/${self.options.teamPublicKey}/changerole`,
                dataType: 'json',
                data: {
                    username: $(this).data('username'),
                    role: $(this).val()
                },
                success: function () {
                    showSuccessNotification(lang.get('js.change_role_success'));
                }
            });
        });

        $(this.options.defaultRoleSelector).bind('change', function (e) {
            $.ajax({
                type: 'PUT',
                url: `/ajax/team/${self.options.teamPublicKey}/changedefaultrole`,
                dataType: 'json',
                data: {
                    default_role: $(this).val()
                },
                success: function () {
                    showSuccessNotification(lang.get('js.change_default_role_success'));
                }
            });
        });

    }

    /**
     * All dungeon route tables on this page need to know what the user may do with their routes.
     * @private
     */
    _configureRouteTables() {
        // getInlineCode() answers a lone instance instead of an array when the page has one table
        let routesTablesInlineCode = [].concat(_inlineManager.getInlineCode('dungeonroute/table'));

        for (let routesTableInlineCode of routesTablesInlineCode) {
            let tableView = routesTableInlineCode.getTableView();
            tableView.setIsUserModerator(this.options.userIsModerator);
            if (typeof tableView.setCanRemoveOwnRoutes === 'function') {
                tableView.setCanRemoveOwnRoutes(this.options.userCanRemoveOwnRoute);
            }
        }
    }

    /**
     * The drawer's "Add routes" button opens it; the host owns the toast and Undo. The drawer's source
     * never lists routes that are on a team, and its max caps one add at what the endpoint accepts, so
     * every open after the first starts from a fresh page with nothing marked as already added.
     * @param {CommonDungeonRoutePicker} routePicker
     * @private
     */
    _activateRoutePicker(routePicker) {
        let self = this;

        this._routePicker = routePicker;

        routePicker.onConfirmed(this._onRoutesAdded.bind(this));

        routePicker.dialog.onShow(function () {
            self._routePicker.setExistingPublicKeys([]);
            self._routePicker.reload();
        });
    }

    /**
     * @param {{publicKeys: string[], response: {public_keys: string[]}|undefined}} result
     * @private
     */
    _onRoutesAdded(result) {
        let self = this;

        // Routes that were on the team already are not the drawer's to undo
        let addedPublicKeys = result.response && Array.isArray(result.response.public_keys) ?
            result.response.public_keys : result.publicKeys;

        this._refreshRoutesTable();

        if (addedPublicKeys.length === 0) {
            return;
        }

        showSuccessNotification(this._getRoutesAddedText(addedPublicKeys.length), {
            timeout: 8000,
            buttons: [
                Noty.button(lang.get('js.team_add_routes_undo_label'), 'btn btn-sm btn-light', function (n) {
                    n.close();
                    self._undoAddRoutes(addedPublicKeys);
                }),
            ],
        });
    }

    /**
     * @param {Number} count
     * @returns {string}
     * @private
     */
    _getRoutesAddedText(count) {
        return count === 1 ?
            lang.get('js.team_add_route_successful') :
            lang.get('js.team_add_routes_successful', {count: count});
    }

    /**
     * Undo is the team's own remove, once per added route.
     * @param {string[]} publicKeys
     * @private
     */
    _undoAddRoutes(publicKeys) {
        let self = this;

        // Every remove settles before the table refreshes, whether it succeeded or not
        let removals = publicKeys.map(function (publicKey) {
            let removal = $.Deferred();

            $.ajax({
                type: 'POST',
                url: `/ajax/team/${self.options.teamPublicKey}/route/${publicKey}`,
                data: {
                    _method: 'DELETE'
                },
                dataType: 'json',
            }).done(() => removal.resolve(true)).fail(() => removal.resolve(false));

            return removal.promise();
        });

        $.when.apply($, removals).done(function () {
            let isEveryRemovalSuccessful = Array.prototype.slice.call(arguments).every(isSuccessful => isSuccessful);
            if (isEveryRemovalSuccessful) {
                showInfoNotification(lang.get('js.team_add_routes_undone'));
            } else {
                showErrorNotification(lang.get('js.team_add_routes_undo_failed'));
            }

            self._refreshRoutesTable();
        });
    }

    /**
     * @private
     */
    _refreshRoutesTable() {
        $(this.options.dungeonrouteFilterSelector).trigger('click');
    }

    /**
     * Gets icon data for a role.
     * @param {string} roleName The name of the role you want icon data for.
     * @returns {TeamRoleIcon|false}
     * @private
     */
    _getIcon(roleName) {
        // Matching roles to icons
        let icons = [{
            name: 'member',
            icon: 'fa-eye',
            label: lang.get('js.team_member')
        }, {
            name: 'collaborator',
            icon: 'fa-edit',
            label: lang.get('js.team_collaborator')
        }, {
            name: 'moderator',
            icon: 'fa-user-cog',
            label: lang.get('js.team_moderator')
        }, {
            name: 'admin',
            icon: 'fa-crown',
            label: lang.get('js.team_admin')
        }];

        /** @type {TeamRoleIcon|false} */
        let result = false;

        // For each role there exists
        for (let roleCandidateIndex in icons) {
            if (icons.hasOwnProperty(roleCandidateIndex)) {
                let roleCandidate = icons[roleCandidateIndex];
                // Match assignable role with candidate
                if (roleName === roleCandidate.name) {
                    // Found what we're looking for, push the result
                    result = roleCandidate;
                    break;
                }
            }
        }

        return result;
    }

    _grantAdFreeGiveaway(userId, add, trigger) {
        let self = this;

        guardedAjaxClick(trigger, {
            type: 'POST',
            url: `/ajax/team/${self.options.teamPublicKey}/member/${userId}/adfree`,
            data: add ? {} : {
                _method: 'DELETE'
            },
            dataType: 'json',
            failed: function () {
                if (add) {
                    showErrorNotification(lang.get('js.ad_free_giveaway_add_failed'));
                } else {
                    showErrorNotification(lang.get('js.ad_free_giveaway_remove_failed'));
                }
            },
            success: function () {
                if (add) {
                    showSuccessNotification(lang.get('js.ad_free_giveaway_add_success'));
                } else {
                    showSuccessNotification(lang.get('js.ad_free_giveaway_remove_success'));
                }

                // Give user a second to read the notification
                setTimeout(function () {
                    window.location.reload();
                }, 2000);
            }
        });
    }

    _removeUserFromTeam(userId) {
        let self = this;

        $.ajax({
            type: 'POST',
            url: `/ajax/team/${self.options.teamPublicKey}/member/${userId}`,
            data: {
                _method: 'DELETE'
            },
            dataType: 'json',
            success: function () {

                // Remove the user from the data
                for (let index in self.options.data) {
                    // If we found the index in the data of the row we just removed..
                    if (self.options.data.hasOwnProperty(index) && self.options.data[index].user_id === userId) {
                        // Remove it from the data array
                        self.options.data.splice(index, 1);
                        break;
                    }
                }

                // Redirect to the home page
                if (userId === self.options.currentUserId) {
                    window.location.href = '/';
                } else {
                    showSuccessNotification(lang.get('js.remove_member_success'));

                    self.refreshTeamMembersTable();
                }
            }
        });
    }

    /**
     * DataTables writes a cell's string as HTML, and a member's name is another user's text.
     */
    _renderName(data, type, row, meta) {
        return Handlebars.escapeExpression(data);
    }

    /**
     * Refreshes the table with the current data.
     */
    refreshTeamMembersTable() {
        let self = this;

        let $table = $(this.options.teamMembersTableSelector);
        if (this._dt !== null) {
            this._dt.destroy();
            $table.empty();
        }

        /** @type {Object[]} */
        let columns = [{
            'data': 'name',
            'title': lang.get('js.name_label'),
            'width': '45%',
            'render': function (data, type, row, meta) {
                return self._renderName(data, type, row, meta);
            }
        }, {
            'data': 'join_date',
            'title': lang.get('js.join_date_label'),
            'width': '20%',
            'className': 'd-none d-lg-table-cell'
        }];

        // Only admins/moderators have the option to remove members from a team
        if (self.options.userIsModerator) {
            columns.push({
                'data': 'assignable_roles',
                'title': lang.get('js.assignable_roles_label'),
                'width': '20%',
                'render': function (data, type, row, meta) {
                    let roles = [];

                    // Match the valid roles with roles above
                    let assignableRoles = row.assignable_roles;
                    for (let roleIndex in assignableRoles) {
                        if (assignableRoles.hasOwnProperty(roleIndex)) {
                            // Fetch the role..
                            let assignableRole = assignableRoles[roleIndex];

                            let icon = self._getIcon(assignableRole);
                            if (icon !== false) {
                                roles.push(icon);
                            }
                        }
                    }

                    let result;
                    if (roles.length === 0) {
                        // Every role a member can have has an icon
                        let icon = /** @type {TeamRoleIcon} */ (self._getIcon(data));

                        // Handlebars the entire thing
                        let template = Handlebars.templates['team_member_table_permissions_self_template'];
                        let templateData = $.extend({}, getHandlebarsDefaultVariables(), {
                            icon: icon.icon,
                            label: icon.label,
                            self: self.options.currentUserName === row.name
                        });

                        result = template(templateData);
                    } else {
                        // Handlebars the entire thing
                        let template = Handlebars.templates['team_member_table_permissions_template'];
                        let templateData = $.extend({}, getHandlebarsDefaultVariables(), {
                            username: row.name,
                            role: row.role,
                            is_admin: row.role === 'admin',
                            roles: roles,
                            self: self.options.currentUserName === row.name
                        });

                        result = template(templateData);
                    }
                    return result;
                },
                'orderable': false
            });
        } else {
            columns.push({
                'data': 'role',
                'title': lang.get('js.role_label'),
                'width': '20%',
                'render': function (data, type, row, meta) {
                    return _.startCase(_.toLower(row.role));
                },
                'orderable': true
            });
        }

        columns.push({
            'data': 'join_date',
            'title': lang.get('js.actions_label'),
            'width': '15%',
            'render': function (data, type, row, meta) {
                let result = '';
                let template = null;
                if (row.user_id === self.options.currentUserId) {
                    // Handlebars the entire thing
                    template = Handlebars.templates['team_member_table_actions_self_template'];
                    // Admins can remove all - but moderators cannot remove admins
                } else if (self.options.userIsModerator && ((self.options.currentUserRole === 'moderator' && row.role !== 'admin') || self.options.currentUserRole === 'admin')) {
                    // Handlebars the entire thing
                    template = Handlebars.templates['team_member_table_actions_template'];
                }

                if (template !== null) {
                    let userData = self.getDataByUserId(row.user_id);

                    let templateData = $.extend({}, getHandlebarsDefaultVariables(), {
                        user_id: row.user_id,
                        can_current_user_ad_free_giveaway: self.options.adFreeGiveawayLeft > 0,
                        has_ad_free: userData.has_ad_free,
                        has_ad_free_giveaway: userData.has_ad_free_giveaway,
                        has_ad_free_giveaway_by_current_user: userData.has_ad_free_giveaway_by_current_user,
                    });

                    result = template(templateData);
                }
                return result;
            }
        });

        this._dt = $table.DataTable(/** @type {any} */ ({
            'data': this.options.data,
            'searching': false,
            'bLengthChange': false,
            'columns': columns,
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                'emptyTable': lang.get('js.datatable_no_members_in_table')
            })
        }));

        $('.ad_free_giveaway_add').unbind('click').bind('click', function (e) {
            self._grantAdFreeGiveaway(parseInt($(this).data('userid')), true, this);
        });

        $('.ad_free_giveaway_remove').unbind('click').bind('click', function (e) {
            self._grantAdFreeGiveaway(parseInt($(this).data('userid')), false, this);
        });

        $('.remove_user_btn').unbind('click').bind('click', function (e) {
            self._confirmRemoveMember(parseInt($(this).data('userid')));
        });

        $('.leave_team_btn').unbind('click').bind('click', function (e) {
            self._confirmLeaveTeam(parseInt($(this).data('userid')));
        });
    }

    /**
     * Asks before deleting the team, naming the deletion on the confirm button.
     * @private
     */
    _confirmDeleteTeam() {
        let self = this;

        showConfirmYesCancel(lang.get('js.delete_team_confirm_label'), function () {
            // Change the method to DELETE
            $(self.options.detailsMethodInputSelector).val('DELETE');
            // Submit the form
            $(self.options.detailsFormSelector).submit();
        }, null, {
            type: 'error',
            yesLabel: lang.get('js.delete_team_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });
    }

    /**
     * Asks before removing a member from the team, naming the removal on the confirm button.
     * @param {number} userId
     * @private
     */
    _confirmRemoveMember(userId) {
        let self = this;

        showConfirmYesCancel(lang.get('js.remove_member_confirm_label'), function () {
            self._removeUserFromTeam(userId);
        }, null, {
            type: 'error',
            yesLabel: lang.get('js.remove_member_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });
    }

    /**
     * Asks before the current user leaves the team; leaving as its last member disbands it.
     * @param {number} userId
     * @private
     */
    _confirmLeaveTeam(userId) {
        let self = this;
        let disbands = this.options.data.length === 1;

        showConfirmYesCancel(lang.get(disbands ? 'js.leave_team_disband_confirm_label' : 'js.leave_team_confirm_label'), function () {
            self._removeUserFromTeam(userId);
        }, null, {
            type: 'error',
            yesLabel: lang.get(disbands ? 'js.leave_team_disband_confirm_yes' : 'js.leave_team_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });
    }

    /**
     *
     * @param {number} userId
     * @returns {Object|null}
     */
    getDataByUserId(userId) {
        let result = null;

        for (let index in this.options.data) {
            let userData = this.options.data[index];
            if (userData.user_id === userId) {
                result = userData;
                break;
            }
        }

        return result;
    }

    refreshInviteLink() {
        let self = this;

        $.ajax({
            type: 'POST',
            url: `/ajax/team/${this.options.teamPublicKey}/refreshlink`,
            dataType: 'json',
            success: function (response) {
                $(self.options.inviteLinkInputSelector).val(response.new_invite_link);

                showInfoNotification(lang.get('js.invite_link_refreshed'));
            }
        });

    }
}
