import type {Api, ColumnOptions} from 'datatables.net';
import {ajaxRequest} from '../../ajaxrequest.ts';
import {copyToClipboard, getHandlebarsDefaultVariables} from '../../util.ts';
import {VanityKeyField} from '../../vanitykeyfield.ts';
import {InlineCode} from '../inlinecode.ts';
import type {TeamEditTabsOverview} from './edittabs/overview.ts';
import type {TeamEditTabsRunSheet} from './edittabs/runsheet.ts';
import {guardedAjaxClick, showConfirmYesCancel, showErrorNotification, showInfoNotification, showSuccessNotification, showWarningNotification} from '../layouts/app.ts';

export interface TeamEditMember {
    user_id: number;
    name: string;
    join_date: string;
    role: string;
    /** The roles the current user may give this member. */
    assignable_roles: string[];
    has_ad_free: boolean;
    has_ad_free_giveaway: boolean;
    has_ad_free_giveaway_by_current_user: boolean;
}

export interface TeamEditOptions {
    overviewInlineId: string;
    runSheetInlineId: string;
    routesTableInlineId: string;
    /** Null when the user may not add routes to the team. */
    routePickerInlineId: string | null;
    data: TeamEditMember[];
    teamName: string;
    teamListUrl: string;
    changeRoleUrl: string;
    /** With :publicKey in place of the route's public key. */
    removeRouteUrl: string;
    /** With :id in place of the member's user id, as are the two urls below. */
    removeMemberUrl: string;
    removalImpactUrl: string;
    adFreeGiveawayUrl: string;
    refreshInviteLinkUrl: string;
    userIsModerator: boolean;
    /** Whether the user may take the routes they wrote themselves out of the team. */
    userCanRemoveOwnRoute: boolean;
    currentUserId: number;
    currentUserName: string;
    currentUserRole: string | null;
    adFreeGiveawayLeft: number;
    tabsSelector: string;
    routesTabSelector: string;
    routesTableSelector: string;
    routeCountSelector: string;
    allRoutesSelector: string;
    noRoutesSelector: string;
    memberCountSelector: string;
    inviteLinkCopyButtonSelector: string;
    inviteLinkInputSelector: string;
    inviteLinkRefreshSelector: string;
    addRouteBtnSelector: string;
    deleteTeamSelector: string;
    dungeonrouteFilterSelector: string;
    teamMembersTableSelector: string;
    detailsMethodInputSelector: string;
    detailsFormSelector: string;
}

/** What the team loses when a member leaves or is removed. */
export interface TeamMemberRemovalImpact {
    route_count: number;
    /** Null when nobody is promoted. */
    new_admin_name: string | null;
    disbands_team: boolean;
}

export interface TeamRoleIcon {
    name: string;
    icon: string;
    label: string;
}

export class TeamEdit extends InlineCode {
    declare options: TeamEditOptions;
    declare _dt: Api<TeamEditMember> | null;
    declare _routePicker: CommonDungeonRoutePicker | null;

    constructor(id: string, bladePath: string, options: TeamEditOptions) {
        super(id, bladePath, options);
        this._dt = null;
        this._routePicker = null;
    }

    activate() {
        super.activate();

        let self = this;

        this._configureRouteTables();

        VanityKeyField.bindAll(document.querySelector(this.options.detailsFormSelector) ?? document);

        $(this.options.inviteLinkCopyButtonSelector).unbind('click').bind('click', function () {
            // Selecting the field itself: the dialog takes the focus back from an element outside it
            copyToClipboard($(self.options.inviteLinkInputSelector).val()!, $(self.options.inviteLinkInputSelector));
        });

        // Refresh invite link
        $(this.options.inviteLinkRefreshSelector).unbind('click').bind('click', function () {
            self.refreshInviteLink();
        });

        if (this.options.routePickerInlineId) {
            this._activateRoutePicker((_inlineManager.getInlineCodeById(this.options.routePickerInlineId) as CommonDungeonRoutePicker));
        }

        $(this.options.deleteTeamSelector).unbind('click').bind('click', function (clickEvent) {
            self._confirmDeleteTeam();

            clickEvent.preventDefault();
        });

        this._bindTeamMembersTable();
        this.refreshTeamMembersTable();
        this._bindRouteCount();
        this._bindTabs();

        // Removing, deleting or unpublishing a route in the table can open a gap on the run sheet
        $(this.options.routesTableSelector).on('routeschanged', () => this._reloadRunSheet());
    }

    /**
     * @private
     */
    _bindTabs() {
        let self = this;

        $(this.options.tabsSelector).on('shown.bs.tab', 'a', function () {
            // The arrow keys switch tabs without a click
            history.replaceState(undefined, '', $(this).attr('href'));
            this.scrollIntoView({block: 'nearest', inline: 'nearest'});

            if ($(this).is(self.options.routesTabSelector)) {
                // Refresh the table to trigger the preview being generated properly
                $(self.options.dungeonrouteFilterSelector).trigger('click');
            }

            // Fix members data table being in a separate tab ignoring width
            // https://datatables.net/examples/api/tabs_and_scrolling.html
            $.fn.dataTable.tables({visible: true, api: true}).columns.adjust();
        });
    }

    /**
     * Keeps the number on the routes tab right while routes are added and removed, and the table out of sight while the
     * team has none. The table's own total counts only what matches its filters, and it opens filtered by season.
     * @private
     */
    _bindRouteCount() {
        let self = this;

        $(this.options.routesTableSelector).on('draw.dt', function () {
            let dt = $(this).DataTable();
            let response = (dt.ajax.json() as {teamRouteCount: number} | undefined);

            if (typeof response !== 'undefined') {
                let routeCount = response.teamRouteCount;

                $(self.options.routeCountSelector).text(routeCount);
                $(self.options.noRoutesSelector).prop('hidden', routeCount > 0);

                let $allRoutes = $(self.options.allRoutesSelector);
                let wasHidden = $allRoutes.prop('hidden');
                $allRoutes.prop('hidden', routeCount === 0);
                if (wasHidden && routeCount > 0) {
                    // Drawn while hidden, its columns have no width yet
                    dt.columns.adjust();
                }
            }
        });
    }

    /**
     * Only the rows of the current page are in the document, and rebuilding the table replaces all of them, so the
     * handlers sit on the table itself.
     * @private
     */
    _bindTeamMembersTable() {
        let self = this;

        $(this.options.teamMembersTableSelector)
            .on('draw.dt', function () {
                refreshSelectPickers();
            })
            .on('change', 'select.role_selection', function () {
                self._changeRole(`${$(this).data('username')}`, `${$(this).val()}`);
            })
            .on('click', '.ad_free_giveaway_add', function () {
                self._grantAdFreeGiveaway(parseInt($(this).data('userid')), true, this);
            })
            .on('click', '.ad_free_giveaway_remove', function () {
                self._grantAdFreeGiveaway(parseInt($(this).data('userid')), false, this);
            })
            .on('click', '.remove_user_btn', function () {
                self._confirmRemoveMember(parseInt($(this).data('userid')));
            })
            .on('click', '.leave_team_btn', function () {
                self._confirmLeaveTeam(parseInt($(this).data('userid')));
            });
    }

    /**
     * @private
     */
    _changeRole(username: string, role: string) {
        let self = this;

        ajaxRequest({
            type: 'PUT',
            url: this.options.changeRoleUrl,
            dataType: 'json',
            data: {
                username: username,
                role: role
            },
            success: function () {
                let member = self.options.data.find(candidate => candidate.name === username);
                if (typeof member !== 'undefined') {
                    member.role = role;
                }

                showSuccessNotification(lang.get('js.change_role_success'));
            }
        }).fail(function () {
            // Puts the dropdown back on the role the member still has
            self._dt?.rows().invalidate().draw(false);
        });
    }

    /**
     * All dungeon route tables on this page need to know what the user may do with their routes.
     * @private
     */
    _configureRouteTables() {
        // getInlineCode() answers a lone instance instead of an array when the page has one table
        let routesTablesInlineCode = ([] as DungeonRouteTable[]).concat(_inlineManager.getInlineCode('dungeonroute/table') as DungeonRouteTable | DungeonRouteTable[]);

        for (let routesTableInlineCode of routesTablesInlineCode) {
            let tableView = routesTableInlineCode.getTableView();
            tableView.setIsUserModerator!(this.options.userIsModerator);
            if (typeof tableView.setCanRemoveOwnRoutes === 'function') {
                tableView.setCanRemoveOwnRoutes(this.options.userCanRemoveOwnRoute);
            }
        }
    }

    /**
     * The drawer's "Add routes" button opens it; the host owns the toast and Undo. The drawer's source
     * never lists routes that are on a team, and its max caps one add at what the endpoint accepts, so
     * every open after the first starts from a fresh page with nothing marked as already added.
     * @private
     */
    _activateRoutePicker(routePicker: CommonDungeonRoutePicker) {
        let self = this;

        this._routePicker = routePicker;

        routePicker.onConfirmed(this._onRoutesAdded.bind(this));

        routePicker.dialog.onShow(function () {
            self._routePicker!.setExistingPublicKeys([]);
            self._routePicker!.reload();
        });
    }

    /**
     * @private
     */
    _onRoutesAdded(result: {publicKeys: string[], response: {public_keys: string[], unpublished_public_keys?: string[]} | undefined}) {
        let self = this;

        // Routes that were on the team already are not the drawer's to undo
        let addedPublicKeys = result.response && Array.isArray(result.response.public_keys) ?
            result.response.public_keys : result.publicKeys;

        this._refreshRoutesTable();

        if (addedPublicKeys.length === 0) {
            return;
        }

        let text = this._getRoutesAddedText(addedPublicKeys.length);
        let unpublishedCount = result.response?.unpublished_public_keys?.length ?? 0;
        if (unpublishedCount > 0) {
            text += `<br>${lang.get(`js.team_add_routes_unpublished_${unpublishedCount === 1 ? 'one' : 'many'}`, {count: unpublishedCount})}`;
        }

        let showNotification = unpublishedCount > 0 ? showWarningNotification : showSuccessNotification;
        showNotification(text, {
            timeout: 8000,
            buttons: [
                Noty.button(lang.get('js.team_add_routes_undo_label'), 'btn btn-sm btn-light', function (n: Noty) {
                    n.close();
                    self._undoAddRoutes(addedPublicKeys);
                }),
            ],
        });
    }

    /**
     * @private
     */
    _getRoutesAddedText(count: number): string {
        return count === 1 ?
            lang.get('js.team_add_route_successful') :
            lang.get('js.team_add_routes_successful', {count: count});
    }

    /**
     * Undo is the team's own remove, once per added route.
     * @private
     */
    _undoAddRoutes(publicKeys: string[]) {
        let self = this;

        // Every remove settles before the table refreshes, whether it succeeded or not
        let removals = publicKeys.map(function (publicKey) {
            let removal = $.Deferred();

            ajaxRequest({
                type: 'POST',
                url: self.options.removeRouteUrl.replace(':publicKey', publicKey),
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
        (_inlineManager.getInlineCodeById(this.options.overviewInlineId) as TeamEditTabsOverview).reload();
        this._reloadRunSheet();
    }

    /**
     * @private
     */
    _reloadRunSheet() {
        (_inlineManager.getInlineCodeById(this.options.runSheetInlineId) as TeamEditTabsRunSheet).reload();
    }

    /**
     * Gets icon data for a role.
     * @param roleName The name of the role you want icon data for.
     * @private
     */
    _getIcon(roleName: string): TeamRoleIcon | false {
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

        let result: TeamRoleIcon | false = false;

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

    _grantAdFreeGiveaway(userId: number, add: boolean, trigger: Element) {
        let self = this;

        guardedAjaxClick(trigger, {
            type: 'POST',
            url: self.options.adFreeGiveawayUrl.replace(':id', `${userId}`),
            data: add ? {} : {
                _method: 'DELETE'
            },
            dataType: 'json',
            error: function () {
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

    _removeUserFromTeam(userId: number) {
        let self = this;

        ajaxRequest({
            type: 'POST',
            url: self.options.removeMemberUrl.replace(':id', `${userId}`),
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
                        self.options.data.splice(index as unknown as number, 1);
                        break;
                    }
                }

                // The next page confirms it: this one is closed to them now
                if (userId === self.options.currentUserId) {
                    window.location.href = self.options.teamListUrl;
                } else {
                    showSuccessNotification(lang.get('js.remove_member_success'));

                    self.refreshTeamMembersTable();
                    $(self.options.memberCountSelector).text(self.options.data.length);
                    // The member's routes left the team with them
                    self._refreshRoutesTable();
                }
            }
        });
    }

    /**
     * DataTables writes a cell's string as HTML, and a member's name is another user's text.
     */
    _renderName(data: string, type: string, row: TeamEditMember, meta: object): string {
        return Handlebars.escapeExpression(data);
    }

    /**
     * The roles the current user may give the member, or just the member's role when they may not change it.
     * @private
     */
    _renderAssignableRoles(row: TeamEditMember): string {
        let roles = row.assignable_roles
            .map(assignableRole => this._getIcon(assignableRole))
            .filter((icon): icon is TeamRoleIcon => icon !== false);
        let isSelf = this.options.currentUserName === row.name;

        if (roles.length === 0) {
            // Every role a member can have has an icon
            let icon = (this._getIcon(row.role) as TeamRoleIcon);

            return Handlebars.templates['team_member_table_permissions_self_template']($.extend({}, getHandlebarsDefaultVariables(), {
                icon: icon.icon,
                label: icon.label,
                self: isSelf
            }));
        }

        return Handlebars.templates['team_member_table_permissions_template']($.extend({}, getHandlebarsDefaultVariables(), {
            username: row.name,
            role: row.role,
            is_admin: row.role === 'admin',
            roles: roles,
            self: isSelf
        }));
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

        let columns: ColumnOptions[] = [{
            'data': 'name',
            'title': lang.get('js.name_label'),
            'width': '45%',
            'render': function (data: any, type: string, row: TeamEditMember, meta: object) {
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
                'render': function (data: any, type: string, row: TeamEditMember, meta: object) {
                    return self._renderAssignableRoles(row);
                },
                'orderable': false
            });
        } else {
            columns.push({
                'data': 'role',
                'title': lang.get('js.role_label'),
                'width': '20%',
                'render': function (data: any, type: string, row: TeamEditMember, meta: object) {
                    return _.startCase(_.toLower(row.role));
                },
                'orderable': true
            });
        }

        columns.push({
            'data': 'join_date',
            'title': lang.get('js.actions_label'),
            'width': '15%',
            'render': function (data: any, type: string, row: TeamEditMember, meta: object) {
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
                    let userData = self.getDataByUserId(row.user_id)!;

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

        this._dt = $table.DataTable(({
            'data': this.options.data,
            'searching': false,
            'bLengthChange': false,
            'columns': columns,
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                'emptyTable': lang.get('js.datatable_no_members_in_table')
            })
        } as any));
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
     * Asks before removing a member from the team, naming what the team loses and the removal on the confirm button.
     * @private
     */
    _confirmRemoveMember(userId: number) {
        let self = this;

        this._withRemovalImpact(userId, function (impact) {
            let name = Handlebars.escapeExpression(self.getDataByUserId(userId)!.name);

            self._confirmRemoval(userId, [
                lang.get('js.remove_member_confirm_label', {name: name}),
                self._getRemovedRoutesText('remove_member', impact.route_count),
                self._getNewAdminText(impact.new_admin_name),
            ], lang.get('js.remove_member_confirm_yes'));
        });
    }

    /**
     * Asks before the current user leaves the team; leaving as its last member disbands it.
     * @private
     */
    _confirmLeaveTeam(userId: number) {
        let self = this;

        this._withRemovalImpact(userId, function (impact) {
            self._confirmRemoval(userId, [
                lang.get(impact.disbands_team ? 'js.leave_team_disband_confirm_label' : 'js.leave_team_confirm_label'),
                self._getRemovedRoutesText('leave_team', impact.route_count),
                self._getNewAdminText(impact.new_admin_name),
            ], lang.get(impact.disbands_team ? 'js.leave_team_disband_confirm_yes' : 'js.leave_team_confirm_yes'));
        });
    }

    /**
     * Asked from the server at that moment: routes and roles may have changed since this page was opened.
     * @private
     */
    _withRemovalImpact(userId: number, callback: (impact: TeamMemberRemovalImpact) => void) {
        ajaxRequest<TeamMemberRemovalImpact>({
            type: 'GET',
            url: this.options.removalImpactUrl.replace(':id', `${userId}`),
            dataType: 'json',
            success: callback,
        });
    }

    /**
     * @private
     */
    _confirmRemoval(userId: number, texts: string[], yesLabel: string) {
        let self = this;

        showConfirmYesCancel(texts.filter(text => text !== '').join('<br><br>'), function () {
            self._removeUserFromTeam(userId);
        }, null, {
            type: 'error',
            yesLabel: yesLabel,
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });
    }

    /**
     * @private
     */
    _getRemovedRoutesText(keyPrefix: 'remove_member' | 'leave_team', routeCount: number): string {
        if (routeCount === 0) {
            return '';
        }

        return lang.get(`js.${keyPrefix}_routes_${routeCount === 1 ? 'one' : 'many'}`, {count: routeCount});
    }

    /**
     * @private
     */
    _getNewAdminText(newAdminName: string | null): string {
        return newAdminName === null ? '' : lang.get('js.team_new_admin', {name: Handlebars.escapeExpression(newAdminName)});
    }

    getDataByUserId(userId: number): TeamEditMember | null {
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

        ajaxRequest<{new_invite_link: string}>({
            type: 'POST',
            url: this.options.refreshInviteLinkUrl,
            dataType: 'json',
            success: function (response) {
                $(self.options.inviteLinkInputSelector).val(response.new_invite_link);

                showInfoNotification(lang.get('js.invite_link_refreshed'));
            }
        });

    }
}
