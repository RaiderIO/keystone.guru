import type {Api, ColumnOptions} from 'datatables.net';
import {ajaxRequest} from '../../ajaxrequest.ts';
import {isColorDark} from '../../colorutil.ts';
import {AFFIX_ENCRYPTED, AFFIX_SHROUDED, EXPANSION_SHADOWLANDS, METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED, METRIC_TAG_MDT_COPY_VIEW, cookieDefaultAttributes} from '../../constants.ts';
import {abbreviateNumber, getHandlebarsDefaultVariables} from '../../util.ts';
import {CarouselHandler} from '../common/dungeonroute/handlers/carouselhandler.ts';
import {handlebarsAffixGroupsParse} from '../common/handlebars/affixgroups.ts';
import {handlebarsGroupSetupParse} from '../common/handlebars/groupsetup.ts';
import {handlebarsRouteAttributesParse} from '../common/handlebars/routeattributes.ts';
import {handlebarsThumbnailCarouselParse} from '../common/handlebars/thumbnailcarousel.ts';
import {InlineCode} from '../inlinecode.ts';
import {formatKeyLevels} from '../team/edittabs/assignedroutechanges.ts';
import {ThumbnailRefresh} from './discover/thumbnailrefresh.ts';
import type {AnyTableView, TableViewColumn} from './tableview.ts';

export interface DungeonRouteTableOptions {
    currentUserId: number;
    currentUserPublicKey: string;
    tableView: string;
    viewMode: string;
    tableSelector: string;
    filterButtonSelector: string;
    dungeonSelectId: string;
    affixSelectId: string;
    attributesSelectId: string;
    requirementsSelectId: string;
    tagsSelectId: string;
    tableListViewToggleSelector: string;
    teamPublicKey: string | null;
    /** The teams the user can add routes to. */
    teams: {public_key: string, name: string}[];
    autoCompleteTags: {name: string}[];
    /** Whether own routes offer "Add to collection…". */
    showAddToCollection: boolean;
    /** The route picker drawer deleting several routes at once, null when the view has none. */
    massDeletePickerSelector: string | null;
    listUrl: string;
    /** With :publicKey in place of the route's public key, as are the urls below that act on one route. */
    deleteUrl: string;
    publishedStateUrl: string;
    scheduledPublishUrl: string;
    /** Also with :teamPublicKey, as is removeFromTeamUrl. */
    cloneToTeamUrl: string;
    removeFromTeamUrl: string;
    /** Also with :seasonalType. */
    migrateUrl: string;
    continueUrl: string;
    createTagUrl: string;
    /** With :id in place of the tag's id. */
    deleteTagUrl: string;
}

export interface DungeonRouteTableTag {
    id: number;
    name: string;
    color: string | null;
}

/** A route as /ajax/routes lists it: the keys the table and its templates read. */
export interface DungeonRouteTableRow {
    public_key: string;
    title: string;
    description: string | null;
    author: {id: number, name: string};
    affixes: {affixes: {key: string}[]}[];
    dungeon: {key: string, name: string, expansion: {key: string}};
    has_thumbnail: boolean;
    thumbnails: {url: string}[];
    /** The name of the published state. */
    published: string;
    teeming: number;
    enemy_forces: number;
    enemy_forces_required: number;
    enemy_forces_required_teeming: number;
    rating: number;
    rating_count: number;
    level_min: number | null;
    level_max: number | null;
    views: number;
    views_embed: number;
    metric_aggregations: {category: number, tag: string, value: number}[];
    tags_personal?: DungeonRouteTableTag[];
    tags_team?: DungeonRouteTableTag[];
    mapping_version_id: number;
    dungeon_latest_mapping_version_id: number;
    continuation_season?: {name: string} | null;
    is_upgrade_draft: boolean;
    has_upgrade_draft: boolean;
    scheduled_publish?: {published_state: string, publish_at: string} | null;
}

/** What DataTables hands to the callbacks of a draw. */
export interface DungeonRouteTableDrawSettings {
    json: {data: DungeonRouteTableRow[]};
}

export class DungeonRouteTable extends InlineCode {
    declare options: DungeonRouteTableOptions;
    declare _viewMode: string;
    declare _dt: Api<DungeonRouteTableRow> | null;
    declare _tableView: AnyTableView | null;
    declare _routeData: DungeonRouteTableRow[];
    declare _tagsHandler: DungeonRouteTableTagsHandler;
    declare _teamsHandler: DungeonRouteTableTeam;
    declare carouselHandler: CarouselHandler;

    constructor(id: string, bladePath: string, options: DungeonRouteTableOptions) {
        super(id, bladePath, options);
        this._viewMode = 'biglist';
        this._dt = null;

        this._tableView = null;
        this._routeData = [];
        // Handles the displaying of tags inside the table
        this._tagsHandler = new DungeonRouteTableTagsHandler(this);
        // Handles the
        this._teamsHandler = new DungeonRouteTableTeam(this);

        this.carouselHandler = new CarouselHandler();

        // Init the code
        this.setViewMode(this.options.viewMode);
        let tableView = this.setTableView(this.options.tableView);
        // Make sure the TeamID is set if we need it
        if (typeof tableView.setTeamPublicKey === 'function') {
            tableView.setTeamPublicKey(this.options.teamPublicKey);
        }
    }

    activate() {
        super.activate();

        let self = this;

        $(this.options.filterButtonSelector).unbind('click').bind('click', this._applyFilters.bind(this));

        $(this.options.tableListViewToggleSelector).unbind('click').bind('click', function () {
            // Display the correct table
            self.setViewMode($(this).data('viewmode'));
            self.refreshTable();
        });

        if (this.options.massDeletePickerSelector) {
            $(this.options.massDeletePickerSelector).on('dungeonroutepicker:confirmed', function (event, result) {
                let count = result.publicKeys.length;

                showSuccessNotification(lang.get(`js.routes_delete_successful_${count === 1 ? 'one' : 'many'}`, {count: count}));
                self.redrawKeepingPage();
            });
        }
    }

    /**
     * Applies the filter selection to the table's columns and redraws it. Does nothing while the
     * table has not been built yet: a tab shown from the URL hash can click the filter button
     * before the page's ready callback calls refreshTable().
     * @private
     */
    _applyFilters() {
        if (this._dt === null) {
            return;
        }

        // Build the search parameters
        let dungeonId = $(this.options.dungeonSelectId).val() as string;
        // .val() on a zero-element jQuery collection (e.g. a select that doesn't exist for
        // this table's view) returns undefined, which would otherwise be sent to the server
        // as the literal search value 'undefined' instead of an empty array. See the same
        // guard on requirements/tags below.
        let affixes: any = $(this.options.affixSelectId).val() || [];
        let attributes: any = $(this.options.attributesSelectId).val() || [];

        // Find wherever the columns are we're looking for, then filter using them
        // https://stackoverflow.com/questions/32598279/how-to-get-name-of-datatable-column
        $.each(this._dt.settings().init().columns, (index: number, value: ColumnOptions) => {
            if (value.name === 'dungeon_id') {
                this._dt!.column(index).search(dungeonId);
            } else if (value.name === 'affixes.id') {
                this._dt!.column(index).search(affixes);
            } else if (value.name === 'routeattributes.name') {
                this._dt!.column(index).search(attributes);
            }
        });
        this._dt.draw();
    }

    /**
     * Redraws the table in place after a change to its routes, without resetting to page 1.
     */
    redrawKeepingPage() {
        this._dt!.draw(false);
        $(this.options.tableSelector).trigger('routeschanged');
    }

    /**
     * Steps back one page when a page after the first comes back empty, instead of leaving the user on a
     * 'no routes' page once the last row of that page has left the listing.
     * @param settings DataTables settings of the draw that just finished
     * @private
     */
    _stepBackFromEmptyPage(settings: DungeonRouteTableDrawSettings) {
        if (settings.json.data.length === 0 && this._dt!.page.info().page > 0) {
            this._dt!.page('previous').draw(false);
        }
    }

    /**
     * Gets the view that is handling the display of the table.
     */
    getTableView(): AnyTableView {
        return this._tableView!;
    }

    /**
     * Sets the table to be in profile view mode or not (only show your own routes).
     */
    setTableView(value: string): AnyTableView {
        switch (value) {
            case 'favorites': {
                this._tableView = new FavoritesTableView();
                break;
            }
            case 'profile': {
                this._tableView = new ProfileTableView();
                break;
            }
            case 'userprofile': {
                this._tableView = new UserProfileTableView();
                break;
            }
            case 'team': {
                this._tableView = new TeamTableView();
                break;
            }
            case 'team_route_publishing': {
                this._tableView = new TeamRoutePublishingTableView();
                break;
            }
            case 'routes': {
                this._tableView = new RoutesTableView();
                break;
            }
        }

        console.assert(this._tableView !== null, 'Unable to find tableview for ' + value, this);
        return this._tableView!;
    }

    /**
     * Sets the view mode of this table.
     */
    setViewMode(viewMode: string) {
        this._viewMode = viewMode;
    }

    /**
     * Binds a datatables instance to a jquery element.
     **/
    refreshTable() {
        let self = this;

        // Send cookie
        Cookies.set('routes_viewmode', self._viewMode, cookieDefaultAttributes);

        let $element = $(this.options.tableSelector);

        // Set all to default
        $(this.options.tableListViewToggleSelector).removeClass('btn-default').removeClass('btn-primary').addClass('btn-default');

        // This is now the selected button
        $(`${this.options.tableListViewToggleSelector}.${self._viewMode}`).removeClass('btn-default').addClass('btn-primary');

        if (self._dt !== null) {
            self._dt.destroy();
            $element.empty();
        }

        self._dt = $element.DataTable(({
            'processing': true,
            'serverSide': true,
            'responsive': true,
            'searching': false,
            'ajax': {
                'url': this.options.listUrl,
                'data': function (d: Record<string, any>) {
                    // .val() on a zero-element jQuery collection (e.g. a select that doesn't exist
                    // for this table's view) returns undefined, which would otherwise be serialized
                    // as the literal query string 'requirements=undefined' / 'tags=undefined'
                    d.requirements = $(self.options.requirementsSelectId).val() || [];
                    d.tags = $(self.options.tagsSelectId).val() || [];
                    d = $.extend(d, self._tableView!.getAjaxParameters());
                },
                'cache': false
            },
            'drawCallback': function (settings: DungeonRouteTableDrawSettings) {
                self._stepBackFromEmptyPage(settings);

                // Don't do anything when the message 'no data available' is showing
                if (settings.json.data.length > 0) {
                    // For each row in the body
                    $.each(self._dt!.$('tbody tr'), function (trIndex, trValue) {
                        // For each td in the row
                        $.each($(trValue).find('td'), function (tdIndex, tdValue) {
                            $(tdValue).data('publickey', settings.json.data[trIndex].public_key);
                            $(tdValue).data('authorid', settings.json.data[trIndex].author.id);
                        });
                    });
                }

                self._routeData = settings.json.data;
            },
            'lengthMenu': [25],
            'bLengthChange': false,
            // Order by affixes by default
            'order': [[1 + (self._viewMode === 'biglist' ? 1 : 0), 'asc']],
            'columns': self._getColumns(),
            'searchCols': self._getDefaultSearchColumns(),
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                'emptyTable': lang.get('js.datatable_no_routes_in_table')
            })
        } as any));

        self._dt.on('draw.dt', function (e, settings, json, xhr) {
            refreshTooltips();

            self._tagsHandler.activate();
            self._teamsHandler.activate();

            (new ThumbnailRefresh(`.dungeonroute-refresh-thumbnails`)).refreshHandlers();

            let $publishedStateBtns = $('.dungeonroute-publishedstate');
            $publishedStateBtns.unbind('click').bind('click', function (clickEvent) {
                self._changePublishState($(clickEvent.target).data('publickey'), $(clickEvent.target).data('publishedstate'));
            });

            let $cloneBtns = $('.dungeonroute-clone');
            $cloneBtns.unbind('click').bind('click', self._cloneDungeonRouteClicked);

            let $cloneToTeamBtns = $('.dungeonroute-clone-to-team');
            $cloneToTeamBtns.unbind('click').bind('click', self._promptCloneToTeamClicked.bind(self));

            let $migrateToEncryptedBtns = $('.dungeonroute-migrate-to-encrypted');
            $migrateToEncryptedBtns.unbind('click').bind('click', self._migrateToEncryptedClicked.bind(self));

            let $migrateToShroudedBtns = $('.dungeonroute-migrate-to-shrouded');
            $migrateToShroudedBtns.unbind('click').bind('click', self._migrateToShroudedClicked.bind(self));

            let $continueInSeasonBtns = $('.dungeonroute-continue-in-season');
            $continueInSeasonBtns.unbind('click').bind('click', self._continueInSeasonClicked.bind(self));

            let $deleteBtns = $('.dungeonroute-delete');
            $deleteBtns.unbind('click').bind('click', self._promptDeleteDungeonRouteClicked.bind(self));

            $('.scheduled-publish-save').unbind('click').bind('click', function () {
                let $form     = $(this).closest('.scheduled-publish-form');
                let publicKey = $form.data('public-key');

                ajaxRequest({
                    type: 'PUT',
                    url: self.options.scheduledPublishUrl.replace(':publicKey', publicKey),
                    data: self._getScheduledPublish($form),
                    dataType: 'json',
                    success: function () {
                        showSuccessNotification(lang.get('js.scheduled_publish_saved'));
                        self.redrawKeepingPage();
                    }
                });
            });

            $('.scheduled-publish-clear').unbind('click').bind('click', function () {
                let $form     = $(this).closest('.scheduled-publish-form');
                let publicKey = $form.data('public-key');

                ajaxRequest({
                    type: 'DELETE',
                    url: self.options.scheduledPublishUrl.replace(':publicKey', publicKey),
                    dataType: 'json',
                    success: function () {
                        showSuccessNotification(lang.get('js.scheduled_publish_cleared'));
                        self.redrawKeepingPage();
                    }
                });
            });

            self.carouselHandler.refreshCarousel();
        });

        self._dt.on('click', 'tbody td.clickable', function (clickEvent) {
            // The title is a link of its own, for the keyboard
            if ((clickEvent.target as Element).closest('a') !== null) {
                return;
            }

            let $currentTarget = $(clickEvent.currentTarget as Element);

            window.open(self._getRouteUrl($currentTarget.data('publickey'), parseInt($currentTarget.data('authorid'))));
        });

        self._dt.on('mouseenter', 'tbody tr', function () {
            $(this).addClass('row_selected');
        });

        self._dt.on('mouseleave', 'tbody tr', function () {
            $(this).removeClass('row_selected');
        });
    }

    /**
     * @private
     */
    _renderKeyLevels(row: DungeonRouteTableRow): string {
        return row.level_min === null || row.level_max === null ? '' :
            formatKeyLevels([{min: row.level_min, max: row.level_max}]);
    }

    /**
     * @private
     */
    _getDefaultSearchColumns(): ({search: TableViewColumn['defaultSearch']} | null)[] {
        // Get a list of strings of what columns we want
        let viewColumns = this._tableView!.getColumns(this._viewMode);

        // Map the string columns to actual DT columns and return the result
        let result = [];
        for (let index in viewColumns) {
            // Satisfy PhpStorm..
            if (viewColumns.hasOwnProperty(index)) {
                // Object containing name and width of the column
                let viewColumn = viewColumns[index];

                result.push(
                    viewColumn.hasOwnProperty('defaultSearch') ? {'search': viewColumn.defaultSearch} : null
                );
            }
        }

        return result;
    }

    /**
     * Get the columns based on the current view for the table.
     **/
    _getColumns(): ColumnOptions[] {
        let self = this;

        // dungeonroute_table_profile_actions_template and
        // team_dungeonroute_table_route_actions_own_route both build on this shared partial (see
        // that file for why it's registered here rather than at module load: this always runs
        // before either template is rendered, and only once per table instance).
        Handlebars.registerPartial('dungeonroute_actions_items', Handlebars.templates['dungeonroute_actions_items']);

        let columns: Record<string, ColumnOptions> = {
            preview: {
                'title': lang.get('js.preview_label'),
                'data': 'public_key',
                'name': 'public_key',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return handlebarsThumbnailCarouselParse(row);
                },
                'orderable': false
            },
            title: {
                'title': lang.get('js.title_label'),
                'data': 'title',
                'name': 'title',
                'className': 'test',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return self._renderTitle(data, type, row, meta, false);
                }
            },
            title_description: {
                'title': lang.get('js.title_label'),
                'data': 'title',
                'name': 'title',
                'className': 'test',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return self._renderTitle(data, type, row, meta, true);
                }
            },
            dungeon: {
                'title': lang.get('js.dungeon_label'),
                'data': 'dungeon.name',
                'name': 'dungeon_id',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return lang.get(data);
                },
            },
            features: {
                'title': lang.get('js.features_label'),
                'data': 'affixes',
                'name': 'affixes.id',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return handlebarsBiglistFeaturesParse(row);
                },
            },
            affixes: {
                'title': lang.get('js.affixes_label'),
                'data': 'affixes',
                'name': 'affixes.id',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return handlebarsAffixGroupsParse(data);
                },
                'className': 'd-none d-md-table-cell'
            },
            attributes: {
                'title': lang.get('js.attributes_label'),
                'data': 'route_attributes',
                'name': 'routeattributes.name',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return handlebarsRouteAttributesParse(data);
                },
                // Hide this column when in big list mode; we can't remove it since we need it in order for the filtering
                // to work on the server-side
                'className': this._viewMode === 'biglist' ? 'd-none' : ''
            },
            setup: {
                'title': lang.get('js.setup_label'),
                'data': 'setup',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return handlebarsGroupSetupParse(data);
                },
                'className': 'd-none d-lg-table-cell',
                'orderable': false
            },
            author: {
                'title': lang.get('js.author_label'),
                'data': 'author.name',
                'name': 'author.name',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return self._renderAuthor(data, type, row, meta);
                },
                'className': 'd-none ' + (self._tableView!.getName() === 'profile' ? '' : 'd-lg-table-cell')
            },
            key_level: {
                'title': lang.get('js.key_level_label'),
                'data': 'level_min',
                'name': 'key_level',
                'orderable': false,
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return self._renderKeyLevels(row);
                }
            },
            enemy_forces: {
                'title': lang.get('js.enemy_forces_label'),
                'data': 'enemy_forces',
                'name': 'enemy_forces',
                'orderable': false,
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    let enemyForcesRequired = row.teeming === 1 ? row.enemy_forces_required_teeming : row.enemy_forces_required;
                    let template = Handlebars.templates['dungeonroute_table_profile_enemy_forces_template'];

                    return template($.extend({}, getHandlebarsDefaultVariables(), {
                        enemy_forces: row.enemy_forces,
                        enemy_forces_required: enemyForcesRequired,
                        enough: row.enemy_forces >= enemyForcesRequired
                    }));
                }
            },
            views: {
                'title': lang.get('js.metrics_label'),
                'data': 'views',
                'name': 'views',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    return self._renderViews(data, type, row, meta);
                }
                // 'className': 'd-none {{ $profile ? '' : 'd-lg-table-cell'}}'
            },
            rating: {
                'title': lang.get('js.rating_label'),
                'name': 'rating',
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    let result: string | number = '-';

                    if (row.rating_count !== 0) {
                        result = row.rating as string | number;
                        if (row.rating_count === 1) {
                            result += ' (' + row.rating_count + ' ' + lang.get('js.vote') + ')';
                        } else {
                            result += ' (' + row.rating_count + ' ' + lang.get('js.votes') + ' )';
                        }
                    }

                    return result;
                }
            },
            actions: {
                'title': lang.get('js.actions_label'),
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    let template = Handlebars.templates['dungeonroute_table_profile_actions_template'];

                    return template($.extend({}, getHandlebarsDefaultVariables(), self._getProfileActionsTemplateVariables(row)));
                }
            },
            addremoveroute: {
                'title': lang.get('js.actions_label'),
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    let addRemoveRouteTemplate = self._getAddRemoveRouteTemplate(row);
                    if (addRemoveRouteTemplate === null) {
                        return '';
                    }

                    let {templateName, variables} = addRemoveRouteTemplate;
                    let template = Handlebars.templates[templateName];
                    return template($.extend({}, getHandlebarsDefaultVariables(), variables));
                }
            },
            scheduling: {
                'title': lang.get('js.scheduling_label'),
                'render': function (data: any, type: string, row: DungeonRouteTableRow, meta: object) {
                    let template = Handlebars.templates['team_dungeonroute_table_route_publishing_actions_template'];
                    let scheduledPublish: Partial<NonNullable<DungeonRouteTableRow['scheduled_publish']>> = row.scheduled_publish || {};
                    let publishAt = scheduledPublish.publish_at || '';
                    if (publishAt) {
                        // datetime-local requires YYYY-MM-DDTHH:MM; normalize ISO strings and space-separated formats
                        publishAt = publishAt.replace(' ', 'T').slice(0, 16);
                    }
                    return template($.extend({}, getHandlebarsDefaultVariables(), {
                        public_key:              row.public_key,
                        scheduled_publish_at:    publishAt,
                        scheduled_publish_state: scheduledPublish.published_state || 'world',
                    }));
                }
            }
        };

        // Get a list of strings of what columns we want
        let viewColumns = this._tableView!.getColumns(this._viewMode);

        // Map the string columns to actual DT columns and return the result
        let result = [];
        for (let index in viewColumns) {
            // Satisfy PhpStorm..
            if (viewColumns.hasOwnProperty(index)) {
                // Object containing name and width of the column
                let column = viewColumns[index];
                if (columns.hasOwnProperty(column.name)) {
                    let dtColumn = columns[column.name];
                    dtColumn.width = column.width;
                    dtColumn.className = column.hasOwnProperty('className') ? column.className : '';
                    // Default is clickable
                    dtColumn.className += !column.hasOwnProperty('clickable') || column.clickable === true ? ' clickable' : ' not_clickable';
                    result.push(dtColumn);
                } else {
                    console.error('Unable to find DT column for view column ', column);
                }
            }
        }

        return result;
    }

    /**
     * Picks the action-dropdown Handlebars template AND its variables together for the
     * "addremoveroute" team table column, so the two can never drift apart (unlike returning just
     * the template name and re-deriving the variables from it elsewhere): an owned route on the
     * team gets the full profile-style action set (with "remove from team" added), and a not-owned
     * route gets the team actions for a moderator and nothing for anyone else.
     */
    _getAddRemoveRouteTemplate(row: DungeonRouteTableRow): {templateName: string, variables: Record<string, any>} | null {
        if (row.author.id === this.options.currentUserId) {
            return {
                templateName: 'team_dungeonroute_table_route_actions_own_route',
                variables: this._getProfileActionsTemplateVariables(row),
            };
        }

        if (!this._tableView!.isUserModerator!()) {
            return null;
        }

        return {
            templateName: 'team_dungeonroute_table_route_actions',
            variables: {public_key: row.public_key},
        };
    }

    /**
     * Builds the Handlebars variables shared by the profile actions dropdown and its
     * team-owned-route counterpart (publish state, tag/clone/migrate/delete availability).
     */
    _getProfileActionsTemplateVariables(row: DungeonRouteTableRow): Record<string, any> {
        let rowHasAffix = function (row: DungeonRouteTableRow, targetAffix: string): boolean {
            for (let index in row.affixes) {
                let affixGroup = row.affixes[index];
                for (let affixGroupIndex in affixGroup.affixes) {
                    let affix = affixGroup.affixes[affixGroupIndex];

                    // If the affix group contains an affix with encrypted, it's not possible to migrate
                    if (affix.key === targetAffix) {
                        return true;
                    }
                }
            }
            return false;
        }

        // 9 = Shadowlands, 10 = Dragonflight
        let expansion = row.dungeon.expansion.key;
        let isShadowlandsRoute = expansion === EXPANSION_SHADOWLANDS;
        // let isDragonflightRoute = expansion === EXPANSION_DRAGONFLIGHT;

        let rowHasEncryptedAffix = rowHasAffix(row, AFFIX_ENCRYPTED);
        let rowHasShroudedAffix = rowHasAffix(row, AFFIX_SHROUDED);

        let continuationSeason = row.continuation_season ?? null;

        return {
            public_key: row.public_key,
            published: row.published,
            show_migrate_to_encrypted: isShadowlandsRoute && !rowHasEncryptedAffix && !rowHasShroudedAffix,
            show_migrate_to_shrouded: isShadowlandsRoute && !rowHasShroudedAffix,
            has_new_mapping_version: row.dungeon_latest_mapping_version_id !== row.mapping_version_id,
            show_continue_in_season: continuationSeason !== null,
            continuation_season_name: continuationSeason === null ? null : continuationSeason.name,
            continue_in_season_label: continuationSeason === null ? null :
                lang.get('js.route_continue_in_season_label', {season: continuationSeason.name}),
            continue_in_season_hint: continuationSeason === null ? null :
                lang.get('js.route_continue_in_season_hint', {season: continuationSeason.name}),
            // Both arrive for free through DungeonRoute's $appends
            is_upgrade_draft: row.is_upgrade_draft === true,
            has_upgrade_draft: row.has_upgrade_draft === true,
            // Collections only hold their owner's own routes, and a sandbox route expires
            show_add_to_collection: this.options?.showAddToCollection === true && row.author.id === this.options.currentUserId
        };
    }

    /**
     * The author name is free user text; the cell holds nothing but that text, so escaping is the whole render.
     */
    _renderAuthor(data: string, type: string, row: DungeonRouteTableRow, meta: object): string {
        return Handlebars.escapeExpression(data);
    }

    _renderViews(data: number, type: string, row: DungeonRouteTableRow, meta: object): string {
        let findMetric = function (category: number, tag: string): number {
            for (let i in row.metric_aggregations) {
                let metric = row.metric_aggregations[i];
                if (metric.category === category && metric.tag === tag) {
                    return metric.value;
                }
            }

            return 0;
        }

        let copyView = findMetric(METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_VIEW);
        let copyEmbed = findMetric(METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);

        let template = Handlebars.templates['dungeonroute_table_views_metrics'];
        return template($.extend({}, getHandlebarsDefaultVariables(), {
            views: abbreviateNumber(row.views),
            views_embed: abbreviateNumber(row.views_embed),
            views_exact: `${row.views}/${row.views_embed}`,
            copy_view: abbreviateNumber(copyView),
            copy_embed: abbreviateNumber(copyEmbed),
            copy_exact: `${copyView}/${copyEmbed}`,
        }));
    }

    _getScheduledPublish($form: JQuery): Record<string, any> {
        return {
            published_state: $form.find('select.scheduled-publish-state').val(),
            publish_at: $form.find('.scheduled-publish-at').val(),
        };
    }

    _getRouteUrl(publicKey: string, authorId: number): string {
        // Only link to edit page when YOU are the author of the route.
        // Maybe you have access to edit the route through a team but we're not checking that here
        return this._tableView!.getName() === 'profile' && authorId === this.options.currentUserId ?
            `/${publicKey}/edit` : `/${publicKey}`;
    }

    _renderTitle(data: string, type: string, row: DungeonRouteTableRow, meta: object, showDescription: boolean): string {
        let result;

        let published = Handlebars.templates['dungeonroute_table_title_published'](
            $.extend({}, getHandlebarsDefaultVariables(), {
                published: row.published,
            })
        );

        // The template renders the composed result unescaped so that the published icon's markup
        // survives; the title is free user text and must be escaped here instead.
        let url = Handlebars.escapeExpression(this._getRouteUrl(row.public_key, row.author.id));
        result = `${published} <a class="routes_table_title_link" href="${url}" target="_blank">${Handlebars.escapeExpression(row.title)}</a>`;

        let template = Handlebars.templates['dungeonroute_table_title'];
        let templateData: Record<string, any> = $.extend({}, getHandlebarsDefaultVariables(), {
            title: result,
            description: showDescription ? row.description : null,
        });

        if ((row.hasOwnProperty('tags_personal') && row.tags_personal!.length > 0) ||
            (row.hasOwnProperty('tags_team') && row.tags_team!.length > 0)) {

            let rowTags = (row.hasOwnProperty('tags_personal') ? row.tags_personal : row.tags_team)!;

            let tags: string[] = [];
            for (let index in rowTags) {
                if (rowTags.hasOwnProperty(index)) {
                    let tag = rowTags[index];

                    let template = Handlebars.templates['tag_render_template'];

                    let data = $.extend({}, {
                        edit: false,
                        dark: tag.color === null ? false : isColorDark(tag.color)
                    }, tag);

                    tags.push(template(data));
                }
            }

            // Build the status bar from the template
            templateData.tags = tags.join('');
        }

        return template(templateData);
    }

    /**
     * Changes the publish state of a dungeon route.
     * @private
     */
    _changePublishState(publicKey: string, value: string) {
        let self = this;

        ajaxRequest({
            type: 'POST',
            url: this.options.publishedStateUrl.replace(':publicKey', publicKey),
            data: {
                published_state: value
            },
            dataType: 'json',
            success: function (json) {
                showSuccessNotification(lang.get('js.route_published_state_changed'));
                self.redrawKeepingPage();
            }
        });
    }

    /**
     * Prompts the user to delete a route (called by button press)
     * @private
     */
    _promptDeleteDungeonRouteClicked(clickEvent: JQuery.TriggeredEvent) {
        let self = this;

        showConfirmYesCancel(lang.get('js.route_delete_confirm'), function () {
            let publicKey = $(clickEvent.target).data('publickey');

            ajaxRequest({
                type: 'DELETE',
                url: self.options.deleteUrl.replace(':publicKey', publicKey),
                dataType: 'json',
                success: function (json) {
                    showSuccessNotification(lang.get('js.route_delete_successful'));
                    self.redrawKeepingPage();
                }
            });
        }, null, {
            yesLabel: lang.get('js.route_delete_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });

        // Prevent clicking delete from opening the route after it returns
        clickEvent.preventDefault();
        return false;
    }

    /**
     * Clones a dungeon route.
     * @private
     */
    _cloneDungeonRouteClicked(clickEvent: JQuery.TriggeredEvent): boolean {
        let key = $(clickEvent.target).attr('data-publickey');
        let $form = $('<form>')
            .attr('method', 'POST')
            .attr('action', `/${key}/clone`)
            .attr('target', '_blank')
            .append($('<input>').attr('type', 'hidden').attr('name', '_token').val(csrfToken))
            .appendTo('body');
        ($form[0] as HTMLFormElement).submit();
        $form.remove();

        // Prevent clicking clone from opening the route after it returns
        clickEvent.preventDefault();
        return false;
    }

    /**
     * Clones a dungeon route to a specific team.
     * @private
     */
    _promptCloneToTeamClicked(clickEvent: JQuery.TriggeredEvent) {
        let self = this;
        let publicKey = $(clickEvent.target).data('publickey');
        let template = Handlebars.templates['dungeonroute_table_profile_clone_to_team_template'];

        showConfirmYesCancel(template($.extend({}, getHandlebarsDefaultVariables(), {
            publicKey: publicKey,
            teams: self.options.teams
        })), function () {
            let targetTeam = $(`input[type='radio'][name='clone-to-team-${publicKey}']:checked`).val();

            if (typeof targetTeam === 'undefined') {
                showErrorNotification(lang.get('js.route_clone_select_team'));
                return;
            }

            ajaxRequest({
                type: 'POST',
                url: self.options.cloneToTeamUrl.replace(':publicKey', publicKey).replace(':teamPublicKey', `${targetTeam}`),
                dataType: 'json',
                success: function (json) {
                    showSuccessNotification(lang.get('js.route_clone_successful'));
                    self.redrawKeepingPage();
                }
            });
        }, null, {closeWith: ['button']});

        refreshSelectPickers();
    }

    /**
     * @private
     */
    _migrateToEncryptedClicked(clickEvent: JQuery.TriggeredEvent) {
        this._migrateTo(clickEvent, 'encrypted');
    }

    /**
     * @private
     */
    _migrateToShroudedClicked(clickEvent: JQuery.TriggeredEvent) {
        this._migrateTo(clickEvent, 'shrouded');
    }

    /**
     * @private
     */
    _migrateTo(clickEvent: JQuery.TriggeredEvent, affixName: string): boolean {
        let self = this;
        let publicKey = $(clickEvent.target).data('publickey');

        showConfirmYesCancel(lang.get(`js.route_migration_to_${affixName}_confirm_warning`), function () {
            ajaxRequest({
                type: 'POST',
                url: self.options.migrateUrl.replace(':publicKey', publicKey).replace(':seasonalType', affixName),
                dataType: 'json',
                success: function (json) {
                    showSuccessNotification(lang.get('js.route_migration_successful'));
                    self.redrawKeepingPage();
                }
            });
        }, null, {closeWith: ['button']});

        // Prevent clicking clone from opening the route after it returns
        clickEvent.preventDefault();
        return false;
    }

    /**
     * Copies the route into the newer season its dungeon is part of; the original stays in its own season.
     * @private
     */
    _continueInSeasonClicked(clickEvent: JQuery.TriggeredEvent): boolean {
        let self = this;
        let $target = $(clickEvent.target).closest('.dungeonroute-continue-in-season');
        let publicKey = $target.data('publickey');

        showConfirmYesCancel(lang.get('js.route_continue_in_season_confirm_warning', {season: $target.data('season')}), function () {
            ajaxRequest({
                type: 'POST',
                url: self.options.continueUrl.replace(':publicKey', publicKey),
                dataType: 'json',
                success: function (json) {
                    showSuccessNotification(lang.get('js.route_continue_in_season_successful'));
                    self.redrawKeepingPage();
                }
            });
        }, null, {closeWith: ['button']});

        // Prevent clicking the action from opening the route
        clickEvent.preventDefault();
        return false;
    }

    /**
     * @private
     */
    _reset() {
        $(this.options.dungeonSelectId).val(-1);
        $(this.options.affixSelectId).val([]);
        $(this.options.attributesSelectId).val([]);
        $(this.options.requirementsSelectId).val([]);
        $(this.options.tagsSelectId).val([]);
    }

    overrideSelection(dungeonId: number, affixGroupIds: (string | number)[] = [], attributes: (string | number)[] = [], requirements: (string | number)[] = [], tags: (string | number)[] = []) {
        this._reset();

        $(this.options.dungeonSelectId).val(dungeonId);
        $(this.options.affixSelectId).val(affixGroupIds as string[]);
        $(this.options.attributesSelectId).val(attributes as string[]);
        $(this.options.requirementsSelectId).val(requirements as string[]);
        $(this.options.tagsSelectId).val(tags as string[]);

        refreshSelectPickers();

        // Refresh the list of routes
        $(this.options.filterButtonSelector).trigger('click');
    }

    getRouteDataByPublicKey(publicKey: string): DungeonRouteTableRow | null {
        let result = null;

        for (let index in this._routeData) {
            if (this._routeData.hasOwnProperty(index)) {
                let routeData = this._routeData[index];
                if (routeData.public_key === publicKey) {
                    result = routeData;
                    break;
                }
            }
        }

        return result;
    }
}
