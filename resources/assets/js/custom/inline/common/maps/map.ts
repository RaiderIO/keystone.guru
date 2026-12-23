import {AdminDungeonMap} from '../../../admin/admindungeonmap.ts';
import {DISPLAY_TYPE_ENEMY_WORTH, ENVIRONMENT_LOCAL, MAP_FACADE_STYLE_FACADE, MAP_FACADE_STYLE_SPLIT_FLOORS, MAP_OBJECT_GROUP_MOUNTABLE_AREA, MAP_OBJECT_GROUP_NAMES, MAP_OBJECT_GROUP_WALK_GRAPH, c, cookieDefaultAttributes, setCookieDefaultAttributes} from '../../../constants.ts';
import {DungeonMap} from '../../../dungeonmap.ts';
import {MapContextLiveSession} from '../../../mapcontext/mapcontextlivesession.ts';
import {MapObjectGroup} from '../../../mapobjectgroups/mapobjectgroup.ts';
import {Enemy} from '../../../models/enemy.ts';
import {StateManager} from '../../../statemanager.ts';
import {getDistance, getHandlebarsDefaultVariables, getMapObjectGroup, isNumeric, trimEnd} from '../../../util.ts';
import {InlineCode} from '../../inlinecode.ts';
import {SettingsTabMap} from './editsidebar/settingstabmap.ts';
import {SettingsTabPull} from './editsidebar/settingstabpull.ts';

/**
 * @typedef {Object} CommonMapsMapOptions
 * @property {boolean} embed
 * @property {boolean} edit
 * @property {boolean} readonly
 * @property {boolean} sandbox
 * @property {string} defaultEnemyDisplayType
 * @property {boolean} defaultHeatmapShowTooltips
 * @property {boolean} defaultHeatmapShowOnTop
 * @property {number} defaultUnkilledEnemyOpacity
 * @property {number} defaultUnkilledImportantEnemyOpacity
 * @property {boolean} defaultEnemyAggressivenessBorder
 * @property {string} mapFacadeStyle
 * @property {string} mapFacadeStyleForMappingVersion The style the page's mapping was converted to
 * @property {boolean} mapFacadeStyleForced Whether mapFacadeStyle is forced for this page only (e.g. by an embed)
 * @property {boolean} noUI
 * @property {?number} killZonePathWeightMultiplier
 * @property {boolean} showControls
 * @property {boolean} gestureHandling
 * @property {boolean} zoomToContents
 * @property {string[]} hiddenMapObjectGroups
 * @property {number} defaultZoom
 * @property {number} defaultZoomMax
 * @property {boolean} showAttribution
 * @property {Object|null} dungeonroute
 * @property {string} assetsBaseUrl
 * @property {string} tilesBaseUrl
 * @property {Object} parameters
 * @property {number} floorId
 * @property {string|null} npcCompendiumBaseUrl Null when the visitor's game version has no compendium
 */

/**
 * @property {CommonMapsMapOptions} options
 */
export class CommonMapsMap extends InlineCode {

    constructor(id, bladePath, options) {
        super(id, bladePath, options);
        /** @type {DungeonMap|AdminDungeonMap|null} */
        this._dungeonMap = null;

        this.settingsTabMap = new SettingsTabMap(options);
        this.settingsTabPull = new SettingsTabPull(options);

        this._floorIdChangeSource = null;
    }

    /**
     *
     * @returns {DungeonMap|AdminDungeonMap|null}
     */
    getDungeonMap() {
        return this._dungeonMap;
    }

    activate() {
        super.activate();

        let self = this;

        if (!this.options.noUI) {
            // Snackbars
            getState().register(StateManager.SIGNALS.SNACKBAR_ADD, this, this._onSnackbarAdd.bind(this));
            getState().register(StateManager.SIGNALS.SNACKBAR_REMOVE, this, this._onSnackbarRemove.bind(this));
        }

        // Make sure that navigating back actually moves the floor that we're on
        window.addEventListener('popstate', function (event) {
            // The popstate event is fired each time when the current history entry changes.
            let urlParts = /** @type {Window} */ (event.target).location.pathname.split('/');

            // We start at 1 since it's possible there is no number found. We then default to the default floor
            let targetFloor = 1;
            for (let i = urlParts.length - 1; i >= 0; i--) {
                // Remove anchors
                let urlPart = urlParts[i].replace('#', '');

                // Give us up to 999 indices to have floors for indices/ids
                if (!isNaN(Number(urlPart)) && isNumeric(urlPart) && urlPart.length <= 3) {
                    targetFloor = parseInt(urlPart);
                    break;
                }
            }

            // We're on the mapping site - it's a floor ID
            if (getState().isMapAdmin()) {
                getState().setFloorId(targetFloor);
            } else {
                let newFloorId = /** @type {{id: Number}} */ (getState().getMapContext().getFloorByIndex(targetFloor)).id;
                if (/** @type {{id: Number}} */ (getState().getCurrentFloor()).id !== newFloorId) {
                    getState().setFloorId(newFloorId);
                }
            }
        }, false);

        this._initDefaults();
        this._initDungeonMap();

        getState().register(StateManager.SIGNALS.FLOORID_PAGELOADREQUIRED, this, this._onFloorIdPageLoadRequired.bind(this));

        if (!this.options.noUI) {
            this.settingsTabMap.activate();
            this.settingsTabPull.activate();

            // Register for external changes so that we update our dropdown
            getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this._onFloorIdChanged.bind(this));

            // Sidebar
            this._setupRatingSelection();
            this._setupFloorSelection();
            this._setupMapObjectGroupVisibility();
            this._setupEnemyDisplayTypes();
            this._setupDungeonDifficulty();
            this._setupZoomControl();
            this._setupRailDropdowns();
            this._setupFavorite();
            this._setupLabelToggle();
            this._setupFacadeToggle();

            // Sharing
            if (getState().getMapContext().getDungeon().mdt_supported) {
                $('#share_modal').on('show.bs.modal', this._fetchMdtExportString.bind(this));
            }

            // Only rendered for admins on maps with a dungeon route
            let routeAdminSettingsModal = document.getElementById('edit_route_admin_settings_modal');
            if (routeAdminSettingsModal !== null) {
                routeAdminSettingsModal.addEventListener('show.bs.modal', this._selectModalTab.bind(this));
            }

            // MDT clones button
            $('#map_enemy_visuals_map_mdt_clones_to_enemies').bind('change', function () {
                getState().setMdtMappingModeEnabled(
                    $('#map_enemy_visuals_map_mdt_clones_to_enemies').is(':checked')
                );
            });

            $('#map_enemy_visuals_mdt_auto_solve').unbind('click').bind('click', this._mdtAutoSolve.bind(this));

            // Trigger info popover (only rendered on maps with a dungeon route, not e.g. the admin mapping pages)
            let dungeonRouteInfoPopover = document.getElementById('map_dungeon_route_info_popover');
            if (dungeonRouteInfoPopover !== null) {
                bootstrap.Popover.getOrCreateInstance(dungeonRouteInfoPopover);
            }
            $('#map_dungeon_route_info_popover').on('inserted.bs.popover', function () {
                $('#view_dungeonroute_affixes').html(
                    handlebarsAffixGroupsParse(self.options.dungeonroute.affixes)
                );

                $('#view_dungeonroute_group_setup').html(
                    handlebarsGroupSetupParse(self.options.dungeonroute.setup)
                );

                refreshTooltips($('#view_dungeonroute_affixes .select_icon'));
            });

            // Enemy info should be set on right click
            let enemyMapObjectGroup = this._dungeonMap.mapObjectGroupManager.getEnemyMapObjectGroup();
            let registerEnemyContextMenuFn = function (addEvent) {
                addEvent.data.object.register(Enemy.SIGNALS.ENEMY_CONTEXTMENU, self, self._onEnemyContextMenu.bind(self));
            };
            enemyMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_ADD, this, registerEnemyContextMenuFn);

            // Register it for any enemies that were already added
            for (let index in enemyMapObjectGroup.objects) {
                if (enemyMapObjectGroup.objects.hasOwnProperty(index)) {
                    registerEnemyContextMenuFn({data: {object: enemyMapObjectGroup.objects[index]}});
                }
            }

            $('#userreport_enemy_modal_submit').unbind('click').bind('click', this._submitEnemyUserReport.bind(this));

            this._dungeonMap.leafletMap.on('move', function () {
            });

            // Live sessions
            if (getState().getMapContext() instanceof MapContextLiveSession) {
                $('#rating_select').starRating({
                    onSelect: function (value) {
                        self._rate(value);
                    }
                });
            }
        }
    }

    _initDefaults() {
        let state = getState();

        let isLocal = state.getMapContext().getEnvironment() === ENVIRONMENT_LOCAL;
        setCookieDefaultAttributes({path: '/', sameSite: isLocal ? '' : 'None', secure: !isLocal});
        Cookies.withAttributes(cookieDefaultAttributes);

        let defaultHiddenMapObjectGroups = [MAP_OBJECT_GROUP_MOUNTABLE_AREA, MAP_OBJECT_GROUP_WALK_GRAPH];

        let cookieDefaults = {
            polyline_default_weight: 3,
            polyline_default_color: null,
            hidden_map_object_groups: JSON.stringify(defaultHiddenMapObjectGroups),
            ...Object.fromEntries(defaultHiddenMapObjectGroups.map(
                groupName => [`hidden_map_object_groups_added_${groupName}`, 0]
            )),
            map_facade_style: 'split_floors',
            map_zoom_speed: '50',
            map_number_style: 'enemy_forces',
            kill_zones_number_style: 'percentage',
            pulls_sidebar_floor_switch_visibility: 1,
            dungeon_speedrun_required_npcs_show_all: 0,
            map_heatmap_show_tooltips: 1,
            map_unkilled_enemy_opacity: '50',
            map_unkilled_important_enemy_opacity: '80',
            map_enemy_aggressiveness_border: 0,
            map_enemy_dangerous_border: 0,
            enemy_display_type: 'enemy_portrait',
            echo_cursors_enabled: 1,
            map_controls_show_hide_labels: 1,
            kill_zone_path_weight: 5
        };

        for (let name in cookieDefaults) {
            if (cookieDefaults.hasOwnProperty(name)) {
                let value = Cookies.get(name);
                // If not set at all, or set to empty, re-fill it to fix a bug
                if (typeof value === 'undefined' || (name === 'hidden_map_object_groups' && value === '')) {
                    Cookies.set(name, cookieDefaults[name], cookieDefaultAttributes);
                } else {
                    // Re-set the cookie with the default attributes so that they're always up-to-date
                    Cookies.set(name, value, cookieDefaultAttributes);
                }
            }
        }

        // Groups added after the hidden groups cookie existed start hidden too, once: afterwards the user decides
        for (let groupName of defaultHiddenMapObjectGroups) {
            let addedCookieName = `hidden_map_object_groups_added_${groupName}`;
            if (Cookies.get(addedCookieName) !== '0') {
                continue;
            }

            try {
                let hiddenMapObjectGroups = JSON.parse(Cookies.get('hidden_map_object_groups'));
                if (!hiddenMapObjectGroups.includes(groupName)) {
                    hiddenMapObjectGroups.push(groupName);
                    Cookies.set('hidden_map_object_groups', JSON.stringify(hiddenMapObjectGroups), cookieDefaultAttributes);
                }
                Cookies.set(addedCookieName, 1, cookieDefaultAttributes);
            } catch (e) {
                console.error(e);
            }
        }

        // The cookies above were written directly, not through a StateManager setter
        state.invalidateCookieCache();

        // Another tab may have changed one of them; cookies have no change event to listen to
        window.addEventListener('focus', function () {
            state.invalidateCookieCache();
        }, false);
    }

    /**
     * Initializes the dungeon map. Cannot put this in activate() because that leads to the draw controls being messed up.
     */
    _initDungeonMap() {
        if (getState().isMapAdmin()) {
            this._dungeonMap = new AdminDungeonMap('map', /** @type {import('../../../dungeonmap.ts').DungeonMapOptions} */ (this.options));
        } else {
            this._dungeonMap = new DungeonMap('map', /** @type {import('../../../dungeonmap.ts').DungeonMapOptions} */ (this.options));
        }

        if (this.options.sandbox) {
            $('#start_tutorial').unbind('click').bind('click', function () {
                introjs().start();
            });

            // Bind leaflet virtual tour classes
            let selectors = [
                ['intro_sidebar', '#editsidebar', 'right'],
                ['intro_sidebar_toggle', '#editsidebarToggle', 'right'],

                ['intro_visibility_tools', '.visibility_tools', 'right'],
                ['intro_map_enemy_visuals', '#map_enemy_visuals', 'right'],
                ['intro_map_map_object_group_visibility_container', '#map_map_object_group_visibility_container', 'right'],
                ['intro_floor_selection', '#map_floor_selection_container', 'right'],

                ['intro_route_actions', '.route_actions', 'right'],
                ['intro_route_actions_draw_settings', '#map_draw_settings_btn_container', 'right'],
                ['intro_route_actions_map_login_and_continue', '#map_login_and_continue', 'right'],
                ['intro_route_actions_map_register_and_continue', '#map_register_and_continue', 'right'],
                ['intro_route_actions_save_and_continue', '#map_save_and_continue', 'right'],

                ['intro_route_manipulation_tools', '.route_manipulation_tools', 'top'],
                ['intro_draw_path', '.leaflet-draw-draw-path', 'left'],
                ['intro_draw_mapicon', '.leaflet-draw-draw-mapicon', 'left'],
                ['intro_draw_brushline', '.leaflet-draw-draw-brushline', 'left'],

                ['intro_draw_edit', '.leaflet-draw-edit-edit', 'left'],
                ['intro_draw_remove', '.leaflet-draw-edit-remove', 'left'],

                ['intro_map_enemy_forces_numbers', '#map_enemy_forces_numbers', 'left'],
                ['intro_new_pull', '#killzones_new_pull', 'left'],
            ];

            this._dungeonMap.register(DungeonMap.SIGNALS.MAP_REFRESH, null, function () {
                // Upon map refresh, re-init the tutorial selectors
                let step = 1;
                for (let i = 0; i < selectors.length; i++) {
                    let $selector = $(selectors[i][1]);
                    // Floor selection may not exist
                    if ($selector.length > 0) {
                        let messageKey = selectors[i][0];
                        $selector.attr('data-intro', lang.get(`js.${messageKey}`));
                        $selector.attr('data-position', selectors[i][2]);
                        $selector.attr('data-step', step);

                        step++;
                    }
                }
            });
        }

        // refreshLeafletMap()'s JSDoc says Array, but it hands the center to Leaflet, which takes a LatLng
        /** @type {any} */
        let center = this.options.parameters.hasOwnProperty('lat') && this.options.parameters.hasOwnProperty('lng') ?
            new L.LatLng(this.options.parameters.lat, this.options.parameters.lng) : null;
        let zoom = this.options.parameters.hasOwnProperty('z') ? this.options.parameters.z : null;

        // Refresh the map; draw the layers on it
        this._dungeonMap.refreshLeafletMap(true, center, zoom);
    }

    /**
     *
     * @private
     */
    _setupRatingSelection() {
        let self = this;

        // Rating
        let $mapRatingDropdown = $('#map_rating_dropdown');
        $mapRatingDropdown.find('a:not(.disabled)').unbind('click').bind('click', function () {
            let $this = $(this);

            self._rate($this.data('rating'));

            // Reset all back to non-active
            $('#map_rating_dropdown').find('a:not(.disabled)').each(function (index, element) {
                $(element).removeClass('active');
            });

            // Now toggled this floor on
            $this.addClass('active');
        });
    }


    /**
     *
     * @private
     */
    _setupFloorSelection() {
        // Floor selection
        let $mapFloorSelectionDropdown = $('#map_floor_selection_dropdown');
        $mapFloorSelectionDropdown.find('a:not(.disabled)').unbind('click').bind('click', function () {
            let $this = $(this);
            getState().setFloorId($this.data('value'));

            // Reset all back to non-active
            $('#map_floor_selection_dropdown').find('a:not(.disabled)').each(function (index, element) {
                $(element).removeClass('active');
            });

            // Now toggled this floor on
            $this.addClass('active');
        });
    }

    /**
     *
     * @private
     */
    _setupMapObjectGroupVisibility() {
        let self = this;

        // Map object group visibility
        let $mapObjectGroupVisibilityDropdown = $('#map_map_object_group_visibility_dropdown');
        $mapObjectGroupVisibilityDropdown.empty();

        // Add the header
        $mapObjectGroupVisibilityDropdown.append($('<a>', {
            text: lang.get(`js.header_map_object_group_label`),
            class: 'dropdown-item disabled'
        }));

        let map = getState().getDungeonMap();
        // After load complete, properly toggle the visibility. Then all layers get toggled properly
        map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, this._mapObjectGroupVisibilityChanged);
        // The mouse cursors are toggled from a separate button which we need to handle as well
        getState().register(StateManager.SIGNALS.ECHOCURSORSENABLED_CHANGED, this, this._mapObjectGroupVisibilityChanged);

        let mapObjectGroups = map.mapObjectGroupManager.mapObjectGroups;
        let cookieHiddenMapObjectGroups = [];
        try {
            cookieHiddenMapObjectGroups = JSON.parse(Cookies.get('hidden_map_object_groups'));
        } catch (exception) {
            // ignore
        }

        for (let i in mapObjectGroups) {
            if (mapObjectGroups.hasOwnProperty(i)) {
                let group = mapObjectGroups[i];

                // Skip those groups that we don't want to give the user power over to toggle
                if (!group.isUserToggleable()) {
                    continue;
                }

                // If any of the names of a map object group is found in the array, hide the selection
                let selected = true;
                for (let index in group.names) {
                    if (group.names.hasOwnProperty(index) && cookieHiddenMapObjectGroups.includes(group.names[index])) {
                        selected = false;
                        break;
                    }
                }

                $mapObjectGroupVisibilityDropdown.append($('<a>', {
                    text: lang.get(`js.${group.names[0]}_map_object_group_label`),
                    class: 'dropdown-item ' + (selected ? 'active' : ''),
                    'data-group': group.names[0]
                }));
            }
        }

        // Trigger the change event now to initialize the map object groups
        $mapObjectGroupVisibilityDropdown.find('a:not(.disabled)').unbind('click').bind('click', function () {
            $(this).toggleClass('active');
            self._mapObjectGroupVisibilityChanged();
        });
        this._mapObjectGroupVisibilityChanged();
    }

    /**
     *
     * @private
     */
    _setupDungeonDifficulty() {
        let $dropdown = $('#map_dungeon_difficulty_dropdown');

        let $active = $dropdown.find('a.active:not(.disabled)');
        if ($active.length > 0) {
            /** @type {MapContextDungeonExplore} */ (getState().getMapContext()).setDungeonDifficulty(parseInt($active.data('value')));
        }

        $dropdown.find('a:not(.disabled)').unbind('click').bind('click', function () {
            let $this = $(this);
            /** @type {MapContextDungeonExplore} */ (getState().getMapContext()).setDungeonDifficulty(parseInt($this.data('value')));

            $dropdown.find('a:not(.disabled)').removeClass('active');
            $this.addClass('active');
        });
    }

    /**
     *
     * @private
     */
    _setupEnemyDisplayTypes() {
        // Enemy visual types
        $('#map_enemy_visuals_dropdown').find('a:not(.disabled)').unbind('click').bind('click', function () {
            let $this = $(this);
            getState().setEnemyDisplayType($this.data('value'));

            // Reset all back to non-active
            $('#map_enemy_visuals_dropdown').find('a:not(.disabled)').each(function (index, element) {
                $(element).removeClass('active');
            });

            // Now toggled this visual on
            $this.addClass('active');
        });

        getState().register(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, this, this._refreshEnemyWorthLegend.bind(this));
        this._refreshEnemyWorthLegend();
    }

    /**
     * Shows the legend of the worth score colours only while enemies are coloured by it.
     *
     * @private
     */
    _refreshEnemyWorthLegend() {
        $('#enemy_worth_legend').prop('hidden', getState().getEnemyDisplayType() !== DISPLAY_TYPE_ENEMY_WORTH);
    }

    /**
     *
     * @private
     */
    _setupZoomControl() {
        let self = this;

        $('#map_map_zoom_out_btn').unbind('click').bind('click', function () {
            self._dungeonMap.leafletMap.setZoom(
                self._dungeonMap.leafletMap.getZoom() - c.map.settings.zoomStep
            );
        });
        $('#map_map_zoom_in_btn').unbind('click').bind('click', function () {
            self._dungeonMap.leafletMap.setZoom(
                self._dungeonMap.leafletMap.getZoom() + c.map.settings.zoomStep
            );
        });
    }

    /**
     * Keeps the rail's dropdown menus within the rail's height, which already leaves out the header and any bottom ad.
     * @private
     */
    _setupRailDropdowns() {
        let self = this;

        $('.route_manipulation_tools:not(.top) [data-bs-toggle="dropdown"]').each(function (index, toggle) {
            let rail = toggle.closest('.route_manipulation_tools');
            bootstrap.Dropdown.getOrCreateInstance(toggle, {
                popperConfig: (defaultConfig) => self._getRailDropdownPopperConfig(rail, defaultConfig),
            });
        });
    }

    /**
     * Bootstrap calls this on every show, so the padding follows the rail as the header shrinks or an ad loads.
     * @param {Element} rail
     * @param {Object} defaultConfig Bootstrap's own Popper config for the dropdown
     * @returns {Object}
     * @private
     */
    _getRailDropdownPopperConfig(rail, defaultConfig) {
        let railRect = rail.getBoundingClientRect();
        let padding = {top: railRect.top, bottom: window.innerHeight - railRect.bottom};

        return {
            ...defaultConfig,
            // Fixed, because the rail is a scroll container that would clip the menu
            strategy: 'fixed',
            modifiers: defaultConfig.modifiers.map((modifier) => modifier.name === 'preventOverflow'
                ? {...modifier, options: {...modifier.options, padding: padding}}
                : modifier
            ),
        };
    }

    /**
     *
     * @private
     */
    _setupFavorite() {
        let self = this;

        $('.favorite_star').unbind('mouseenter').bind('mouseenter', function () {
            $(this).toggleClass('favorited');
        }).unbind('mouseout').bind('mouseout', function () {
            $(this).toggleClass('favorited');
        }).unbind('click').bind('click', function () {
            // If it was not favorited, it is now
            let $favorite = $('#favorite');
            let favorited = parseInt(/** @type {string} */ ($favorite.val())) === 0;

            self._favorite(favorited);

            $('.favorite_star').removeClass('favorited').hide();
            let $favorited;
            if (favorited) {
                $favorited = $('#route_favorited').addClass('favorited');
            } else {
                $favorited = $('#route_not_favorited').removeClass('favorited');
            }

            $favorited.show();

            $favorite.val(favorited ? '1' : '0');
        });
    }

    /**
     *
     * @private
     */
    _setupLabelToggle() {
        let self = this;

        let $toggleBtn = $('#map_controls_element_label_toggle_btn').unbind('click').bind('click', function () {
            let $this = $(this);

            let isVisible = parseInt(Cookies.get('map_controls_show_hide_labels')) === 1;
            if (isVisible) {
                self._hideLabels($this);
            } else {
                self._showLabels($this);
            }
        });

        // Initially load the label state
        if (parseInt(Cookies.get('map_controls_show_hide_labels')) === 1) {
            this._showLabels($toggleBtn);
        } else {
            this._hideLabels($toggleBtn);
        }
    }

    /**
     *
     * @param $toggleBtn
     * @private
     */
    _hideLabels($toggleBtn) {
        let $labels = $('.map_controls_element_label_toggle');
        // Align to the center now
        $labels.hide().closest('.btn').removeClass('maximized');
        $toggleBtn.find('i').addClass('fa-chevron-right').removeClass('fa-chevron-left');

        Cookies.set('map_controls_show_hide_labels', 0, cookieDefaultAttributes);
    }

    /**
     *
     * @param $toggleBtn
     * @private
     */
    _showLabels($toggleBtn) {
        let $labels = $('.map_controls_element_label_toggle');
        // Align to the left now
        $labels.show().closest('.btn').addClass('maximized');
        $toggleBtn.find('i').removeClass('fa-chevron-right').addClass('fa-chevron-left');

        Cookies.set('map_controls_show_hide_labels', 1, cookieDefaultAttributes);
    }


    /**
     * @private
     */
    _setupFacadeToggle() {
        let $btn = $('#map_controls_element_facade_toggle_btn');
        if ($btn.length === 0) {
            return;
        }

        $btn.unbind('click').bind('click', function () {
            let current = $btn.data('current');
            let newStyle = current === MAP_FACADE_STYLE_FACADE
                ? MAP_FACADE_STYLE_SPLIT_FLOORS
                : MAP_FACADE_STYLE_FACADE;

            getState().setMapFacadeStyle(newStyle);

            let user = getState().getUser();
            if (user !== null) {
                $.ajax({
                    type: 'PUT',
                    url: `/ajax/user/${user.public_key}`,
                    dataType: 'json',
                    data: {map_facade_style: newStyle, _method: 'PATCH'},
                    complete: () => window.location.reload(),
                });
            } else {
                window.location.reload();
            }
        });
    }

    /**
     * Called when the enemy context menu was triggered
     * @param enemyContextMenuEvent
     * @private
     */
    _onEnemyContextMenu(enemyContextMenuEvent) {
        let enemy = enemyContextMenuEvent.context;
        let visualData = enemy.getVisualData();

        // The modal (and the NPC Compendium tab below) is only relevant on route/explore maps -
        // on e.g. the admin mapping pages this is a no-op
        let enemyDetailsModal = document.getElementById('enemy_details_modal');

        if (visualData !== null && enemyDetailsModal !== null) {
            // Opened synchronously from the user gesture so popup blockers don't intervene. On an
            // embedded route map this can still run inside a sandboxed iframe without
            // `allow-popups` - window.open() then returns null, so fall through to the modal
            // instead of silently doing nothing.
            if (this.options.npcCompendiumBaseUrl !== null &&
                window.open(`${this.options.npcCompendiumBaseUrl}/${enemy.npc.id}`) !== null) {
                return;
            }

            let $title = $('#enemy_details_modal_title_text').html(lang.get(enemy.npc.name));
            if (getState().isMapAdmin()) {
                $title.empty().append(
                    $('<a />').attr('href', `/admin/npc/${enemy.npc.id}`).text(lang.get(enemy.npc.name))
                );
            }

            let template = Handlebars.templates['map_sidebar_enemy_info_template'];
            $('#enemy_details_modal_body').html(template(visualData));

            refreshTooltips($('#enemy_details_modal_body [data-bs-toggle="tooltip"]'));

            this._resetEnemyUserReport(enemy.id);

            bootstrap.Modal.getOrCreateInstance(enemyDetailsModal).show();
        }
    }

    /**
     * The report form is only rendered for logged-in users.
     *
     * @param {Number} enemyId
     * @private
     */
    _resetEnemyUserReport(enemyId) {
        let enemyReportCollapse = document.getElementById('enemy_report_collapse');
        if (enemyReportCollapse === null) {
            return;
        }

        $('#enemy_report_enemy_id').val(enemyId);
        $('#enemy_report_message').val('');
        $('#enemy_report_contact_ok').prop('checked', false);
        bootstrap.Collapse.getOrCreateInstance(enemyReportCollapse, {toggle: false}).hide();
    }

    /**
     *
     * @private
     */
    _submitEnemyUserReport() {
        let enemyId = $('#enemy_report_enemy_id').val();

        $.ajax({
            type: 'POST',
            url: `/ajax/userreport/enemy/${enemyId}`,
            dataType: 'json',
            data: {
                category: $('#enemy_report_category').val(),
                message: $('#enemy_report_message').val(),
                contact_ok: $('#enemy_report_contact_ok').is(':checked') ? 1 : 0
            },
            beforeSend: function () {
                $('#userreport_enemy_modal_submit').hide();
                $('#userreport_enemy_modal_saving').show();
            },
            success: function () {
                bootstrap.Collapse.getOrCreateInstance(document.getElementById('enemy_report_collapse'), {toggle: false}).hide();
                showSuccessNotification(lang.get('js.user_report_enemy_success'));
            },
            complete: function () {
                $('#userreport_enemy_modal_submit').show();
                $('#userreport_enemy_modal_saving').hide();
            }
        });
    }


    /**
     *
     * @private
     */
    _mapObjectGroupVisibilityChanged() {
        let $mapObjectGroupVisibilityDropdown = $('#map_map_object_group_visibility_dropdown');
        if ($mapObjectGroupVisibilityDropdown.length === 0) {
            return;
        }

        /** @type array */
        let hiddenInUI = $mapObjectGroupVisibilityDropdown.find('a:not(.active)').map(function (index, element) {
            return $(element).data('group');
        }).get();

        /** @type array */
        let cookieHiddenMapObjectGroups = [];
        try {
            cookieHiddenMapObjectGroups = JSON.parse(Cookies.get('hidden_map_object_groups'));
        } catch (exception) {
            // ignore
            console.error('Exception!', exception);
        }

        let hiddenMapObjectGroups = [];
        let currentlyUnavailableMapObjectGroups = [];
        // Build a list of elements to hide from the UI
        for (let index in MAP_OBJECT_GROUP_NAMES) {
            let mapObjectGroupName = MAP_OBJECT_GROUP_NAMES[index];
            let group = getMapObjectGroup(mapObjectGroupName);

            if (group instanceof MapObjectGroup) {
                if (hiddenInUI.includes(mapObjectGroupName) ||
                    // If it's managed in another way, and it's current hidden (changed by some other UI element)
                    (!group.isUserToggleable() && !group.isShown())
                ) {
                    hiddenMapObjectGroups.push(mapObjectGroupName);
                    group.setVisibility(false);
                } else {
                    group.setVisibility(true);
                }
            } else {
                currentlyUnavailableMapObjectGroups.push(mapObjectGroupName);
            }
        }

        // If cookieHiddenMapObjectGroups contained any map object groups that are currently unavailable, we must still
        // add them to our current list as to not lose our setting for it
        hiddenMapObjectGroups = hiddenMapObjectGroups.concat(
            cookieHiddenMapObjectGroups.filter(element => currentlyUnavailableMapObjectGroups.includes(element))
        );

        // Update our cookie so that we know upon page refresh
        Cookies.set('hidden_map_object_groups', JSON.stringify(hiddenMapObjectGroups), cookieDefaultAttributes);

    }

    /**
     * Shows the tab named by the `data-modal-tab` attribute of the element that opened the modal, if any.
     *
     * @param {Event & {relatedTarget?: HTMLElement|null}} showModalEvent
     * @private
     */
    _selectModalTab(showModalEvent) {
        let tabSelector = showModalEvent.relatedTarget?.dataset?.modalTab;
        if (!tabSelector) {
            return;
        }

        let tabTrigger = document.querySelector(tabSelector);
        if (tabTrigger !== null) {
            bootstrap.Tab.getOrCreateInstance(tabTrigger).show();
        }
    }

    /**
     *
     * @private
     */
    _fetchMdtExportString() {
        let mapContext = /** @type {MapContextDungeonRoute} */ (getState().getMapContext());

        $.ajax({
            type: 'GET',
            // When in edit mode, never use the cache, when viewing we DO want the cache to avoid excessive server load.
            // Both urls are signed server-side, so useCache cannot be flipped from here
            url: this.options.edit ? mapContext.getMdtExportUrlUncached() : mapContext.getMdtExportUrl(),
            dataType: 'json',
            beforeSend: function () {
                $('.mdt_export_loader_container').show();
                $('.mdt_export_result_container').hide();
            },
            success: function (json) {
                $('#mdt_export_result').val(json.mdt_string);

                // Inject the warnings, if there are any
                if (json.warnings.length > 0) {
                    (new MdtStringNoticesWarnings(json.warnings))
                        .render($('#mdt_export_result_warnings'));
                }

            },
            error: mdtExportAjaxErrorFn,
            complete: function () {
                $('.mdt_export_loader_container').hide();
                $('.mdt_export_result_container').show();
            }
        });
    }

    /**
     * Favorites the current dungeon route, or not.
     * @param value bool
     */
    _favorite(value) {
        $.ajax({
            type: !value ? 'DELETE' : 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/favorite`,
            dataType: 'json',
            success: function (json) {
                showSuccessNotification(lang.get(value ? 'js.dungeonroute_favorite_added_success' : 'js.dungeonroute_favorite_removed_success'));
            }
        });
    }


    /**
     * Rates the current dungeon route or unset it.
     * @param value int
     */
    _rate(value) {
        let isDelete = value === '';
        $.ajax({
            type: isDelete ? 'DELETE' : 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/rate`,
            dataType: 'json',
            data: {
                rating: value
            }
        });
    }

    /**
     *
     * @param snackbarAddEvent
     * @private
     */
    _onSnackbarAdd(snackbarAddEvent) {
        console.assert(this instanceof CommonMapsMap, 'this is not a CommonMapsMap', this);

        let template = Handlebars.templates[
            snackbarAddEvent.data.compact ? 'map_controls_snackbar_compact' : 'map_controls_snackbar'
        ];

        $('#snackbar_container').append(
            template($.extend({}, getHandlebarsDefaultVariables(), {
                id: snackbarAddEvent.data.id,
                html: snackbarAddEvent.data.html
            }))
        );

        // Fire the onDomAdded event if necessary
        if (typeof snackbarAddEvent.data.onDomAdded === 'function') {
            snackbarAddEvent.data.onDomAdded(snackbarAddEvent.data.id);
        }
    }

    /**
     *
     * @param snackbarRemoveEvent
     * @private
     */
    _onSnackbarRemove(snackbarRemoveEvent) {
        console.assert(this instanceof CommonMapsMap, 'this is not a CommonMapsMap', this);

        $(`#${snackbarRemoveEvent.data.id}`).remove();
    }

    /**
     *
     * @param floorIdChangedEvent
     * @private
     */
    _onFloorIdChanged(floorIdChangedEvent) {
        console.assert(this instanceof CommonMapsMap, 'this is not a CommonMapsMap', this);

        if (this._floorIdChangeSource === null) {
            this._floorIdChangeSource = 'external';

            $('#map_floor_selection_dropdown a').removeClass('active').each(function (index, element) {
                let $element = $(element);
                if (parseInt($element.data('value')) === floorIdChangedEvent.data.floorId) {
                    $element.addClass('active');
                }
            });
            this._floorIdChangeSource = null;
        }

        let newUrl = this._getFloorUrl(getState().getCurrentFloor());

        history.pushState({page: 1}, newUrl, newUrl);

        // If the floor ID has changed we must also re-show/hide labels since the map controls get rebuilt
        this._setupLabelToggle();
        this._setupFacadeToggle();

        // Make sure that the sidebar's select picker gets updated with the newly selected value
        refreshSelectPickers();
    }

    /**
     * @param {Object} floorIdPageLoadRequiredEvent
     * @private
     */
    _onFloorIdPageLoadRequired(floorIdPageLoadRequiredEvent) {
        console.assert(this instanceof CommonMapsMap, 'this is not a CommonMapsMap', this);

        window.location.assign(this._getFloorUrl(getState().getMapContext().getFloorById(floorIdPageLoadRequiredEvent.data.floorId)));
    }

    /**
     * @param {Object} floor
     * @returns {string}
     * @private
     */
    _getFloorUrl(floor) {
        console.assert(this instanceof CommonMapsMap, 'this is not a CommonMapsMap', this);

        let pathname = window.location.pathname;
        let pathSplit = trimEnd(pathname, '/').split('/');
        let newUrl = window.location.protocol + '//' + window.location.host;

        if (getState().isMapAdmin()) {
            // Example url: https://keystone.test/admin/dungeon/14/floor/42/mapping
            // Strip the last two elements (<number>/mapping)
            pathSplit.splice(-2);
            pathname = pathSplit.join('/');
            newUrl += `${pathname}/${floor.id}/mapping`;
        } else {
            // Example url: https://keystone.test/bbzlbOX, https://keystone.test/bbzlbOX/2 (last integer is optional)
            if (isNumeric(pathSplit[pathSplit.length - 1])) {
                // Strip the last two elements (<number>/mapping)
                pathSplit.splice(-1);
                pathname = pathSplit.join('/');
            }
            newUrl += `${pathname}/${floor.index}`;
        }

        return newUrl + window.location.search;
    }

    /**
     *
     * @private
     */
    _mdtAutoSolve() {
        let enemiesToSolve = this._getMDTUnmappedEnemies();

        for (let index in enemiesToSolve) {
            let enemyToSolve = enemiesToSolve[index];
            if (enemyToSolve.npc === null) {
                continue;
            }

            let closestValidMdtEnemy = this._getClosestMDTEnemyForEnemy(enemyToSolve);
            if (closestValidMdtEnemy !== null) {
                console.log(`Auto solving enemy ${enemyToSolve.id} - mapping to MDT enemy ${closestValidMdtEnemy.id}/${lang.get(closestValidMdtEnemy.npc.name)}`);
                closestValidMdtEnemy.connectToEnemy(enemyToSolve);
                enemyToSolve.save();
            } else {
                console.log(`Cannot find MDT enemy for ${enemyToSolve.id}/${lang.get(enemyToSolve.npc.name)}`);
            }
        }
    }

    /**
     * @returns {AdminEnemy[]}
     * @private
     */
    _getMDTUnmappedEnemies() {
        let result = [];
        let enemyMapObjectGroup = this._dungeonMap.mapObjectGroupManager.getEnemyMapObjectGroup();

        for (let index in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[index];
            if (!enemy.is_mdt && enemy.mdt_id === null) {
                result.push(enemy);
            }
        }

        return result;
    }

    /**
     *
     * @param {AdminEnemy} targetEnemy
     * @returns {AdminEnemy}
     * @private
     */
    _getClosestMDTEnemyForEnemy(targetEnemy) {
        let result = null;
        let enemyMapObjectGroup = this._dungeonMap.mapObjectGroupManager.getEnemyMapObjectGroup();

        let closestEnemyDistance = 99999999;
        for (let key in enemyMapObjectGroup.objects) {
            let enemyCandidate = enemyMapObjectGroup.objects[key];
            let distance = getDistance([enemyCandidate.lat, enemyCandidate.lng], [targetEnemy.lat, targetEnemy.lng]);
            if (enemyCandidate.is_mdt &&
                targetEnemy.getMdtNpcId() === enemyCandidate.npc_id &&
                targetEnemy.floor_id === enemyCandidate.floor_id &&
                targetEnemy.teeming === enemyCandidate.teeming &&
                closestEnemyDistance > distance) {
                result = enemyCandidate;
                closestEnemyDistance = distance;
            }
        }

        // Make sure we don't match something very far away
        if (closestEnemyDistance > 30) {
            console.warn(`Closest enemy is at ${closestEnemyDistance} - it's too far!`);
            result = null;
        }

        return result;
    }


    cleanup() {
        super.cleanup();

        let enemyMapObjectGroup = this._dungeonMap.mapObjectGroupManager.getEnemyMapObjectGroup();
        for (let index in enemyMapObjectGroup.objects) {
            enemyMapObjectGroup.objects[index].unregister(Enemy.SIGNALS.ENEMY_CONTEXTMENU, this);
        }

        getState().unregister(StateManager.SIGNALS.SNACKBAR_ADD, this);
        getState().unregister(StateManager.SIGNALS.SNACKBAR_REMOVE, this);
        getState().unregister(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, this);
    }
}
