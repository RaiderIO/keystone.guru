const {signalsOf} = require('../../../../test/signals');
// ---------------------------------------------------------------------------
// `dungeonroutesearchsidebar.js` is concatenated into a bundle in the browser and
// references its collaborators as bare globals, so they must be on `globalThis`
// before the class body is evaluated (same pattern as picker.test.js).
//
// The search results are rendered against a real jQuery over jsdom markup; the map
// side (Sidebar, the enemy filters, the map context) is stubbed, since jsdom has no map.
// ---------------------------------------------------------------------------

const fs         = require('node:fs');
const path       = require('node:path');
const jQuery     = require('jquery');
const Handlebars = require('handlebars');
const Lang       = require('lang.js');

const {InlineCode}    = require('../../inlinecode');
globalThis.InlineCode = InlineCode;

const {SearchInlineBase}    = require('../../base/searchinlinebase');
globalThis.SearchInlineBase = SearchInlineBase;
globalThis.SearchHandler    = require('../search/searchhandler').SearchHandler;
globalThis.SearchHandlerDungeonRouteSearch = require('../search/searchhandlerdungeonroutesearch').SearchHandlerDungeonRouteSearch;
globalThis.PickerDungeonRoute = require('../dungeonroute/pickerdungeonroute').PickerDungeonRoute;
globalThis.Sidebar                     = class {};
globalThis.SearchFilterMythicLevel     = class {};
globalThis.SearchFilterTitle           = class {};
globalThis.SearchFilterUser            = class {};
globalThis.SearchFilterIncludedEnemies = class {};
globalThis.SearchFilterExcludedEnemies = class {};
globalThis.CommonMapsDungeonroutecompare = require('./dungeonroutecompare').CommonMapsDungeonroutecompare;

const {CommonMapsDungeonroutesearchsidebar} = require('./dungeonroutesearchsidebar');

const MESSAGES = {
    'en.js':       {
        search_results_label:                  'Search results',
        no_search_results_label:               'No search results found',
        dungeonroute_picker_already_in_label:  'Already added',
        dungeonroute_picker_unpublished_label: 'Unpublished',
        dungeonroute_picker_key_level:         '+:level',
        dungeonroute_picker_key_range:         '+:min - +:max',
        dungeonroute_picker_enemy_forces:      ':count/:required',
        dungeonroute_picker_pulls_one:         '1 pull',
        dungeonroute_picker_pulls_many:        ':count pulls',
        dungeonroute_picker_views:             ':count views',
        dungeonroute_picker_votes:             ':count votes',
        dungeonroute_picker_view_route_label:  'Open route in a new tab',
        dungeonroute_search_compare_max_routes:           'At most :max routes',
        dungeonroute_search_compare_other_mapping_version: 'Another map version',
    },
    'en.dungeons': {ara_kara: 'Ara-Kara'},
};

const ROUTE_COMPARE = {
    maxRoutes:            5,
    mappingVersionId:     7,
    compareUrl:           'https://keystone.guru/compare/arakara/_routekeys_',
    compareUrlRouteKeys:  '_routekeys_',
    hiddenQueryParameter: 'hidden',
    compareLinkSelector:  '#dungeonroute_search_compare_link',
};

const OPTIONS = {
    sidebarSearchResultSelector: '#dungeonroute_search_routes_container',
    enabledStateCookie:          'dungeonroute_search_enabled',
    enabledStateSelector:        '#dungeonroute_search_toggle',
    fallbackImageBaseUrl:        'https://assets/images',
};

/**
 * @param {string} publicKey
 * @returns {Object} A route as the search endpoint lists it.
 */
function route(publicKey) {
    return {
        public_key:                    publicKey,
        title:                         `Route ${publicKey}`,
        url:                           `https://keystone.guru/route/arakara/${publicKey}/route-${publicKey}`,
        published:                     'world',
        level_min:                     2,
        level_max:                     10,
        teeming:                       0,
        views:                         1500,
        rating:                        8,
        rating_count:                  4,
        enemy_forces:                  310,
        enemy_forces_required:         300,
        enemy_forces_required_teeming: 350,
        pull_forces:                   [{enemy_forces: 40, has_boss: false}, {enemy_forces: 0, has_boss: true}],
        has_thumbnail:                 false,
        thumbnails:                    [],
        dungeon:                       {id: 3, name: 'dungeons.ara_kara', key: 'arakara', expansion: {key: 'tww'}},
        mapping_version_id:            7,
    };
}

/**
 * Records which routes the sidebar hands it and whether it draws them. A route takes the lowest free slot, as in the
 * real manager, so the slot order can differ from the order the routes were added in.
 */
class FakeRouteOverlayManager {
    static SIGNALS = signalsOf('RouteOverlayManager');

    constructor(map, maxRoutes) {
        this.map       = map;
        this.maxRoutes = maxRoutes;
        this.slots     = [];
        this.hidden    = [];
        this.enabled   = true;
        this.listeners = [];
    }

    get routes() {
        return this.slots.filter(dungeonRoute => dungeonRoute !== null);
    }

    register(name, listener, fn) {
        this.listeners.push({name, listener, fn});
    }

    unregister(name, listener) {
        this.listeners = this.listeners.filter(entry => entry.name !== name || entry.listener !== listener);
    }

    has(publicKey) {
        return this.routes.some(dungeonRoute => dungeonRoute.publicKey === publicKey);
    }

    add(dungeonRoute) {
        let slot = this.slots.indexOf(null);
        if (slot === -1) {
            this.slots.push(dungeonRoute);
        } else {
            this.slots[slot] = dungeonRoute;
        }
        this._changed('added');
    }

    remove(publicKey) {
        this.slots = this.slots.map(dungeonRoute => dungeonRoute?.publicKey === publicKey ? null : dungeonRoute);
        this.hidden = this.hidden.filter(hiddenPublicKey => hiddenPublicKey !== publicKey);
        this._changed('removed');
    }

    setVisible(publicKey, visible) {
        this.hidden = this.hidden.filter(hiddenPublicKey => hiddenPublicKey !== publicKey).concat(visible ? [] : [publicKey]);
        this._changed('visibility');
    }

    getOverlays() {
        return this.routes.map(dungeonRoute => ({
            getPublicKey: () => dungeonRoute.publicKey,
            isVisible:    () => !this.hidden.includes(dungeonRoute.publicKey),
        }));
    }

    setEnabled(enabled) {
        this.enabled = enabled;
    }

    getShownPublicKeys() {
        return this.enabled ? this.routes.map(dungeonRoute => dungeonRoute.publicKey) : [];
    }

    _changed(change) {
        this.listeners.forEach(entry => entry.fn({data: {change: change}}));
    }
}

describe('CommonMapsDungeonroutesearchsidebar', () => {
    let previousJquery;
    let previousGetState;
    const templatesDir = path.join(__dirname, '../../../../handlebars');
    let ajaxCalls;
    let mapContext;
    let sidebar;

    beforeEach(() => {
        previousJquery   = globalThis.$;
        previousGetState = globalThis.getState;
        globalThis.$     = jQuery;

        globalThis.lang = new Lang({messages: MESSAGES, locale: 'en'});
        globalThis.getHandlebarsDefaultVariables = () => MESSAGES['en.js'];
        globalThis.Handlebars                    = Handlebars;
        Handlebars.templates = {};
        ['dungeonroute_picker_row', 'map_sidebar_dungeon_route_search_results'].forEach((name) => {
            Handlebars.templates[name] = Handlebars.compile(
                fs.readFileSync(path.join(templatesDir, `${name}.handlebars`), 'utf8'),
            );
        });

        ajaxCalls = [];
        jQuery.ajax = vi.fn((settings) => {
            ajaxCalls.push(settings);
        });

        let shownRoute = null;
        mapContext     = {
            getDungeonRoute: vi.fn(() => shownRoute),
            setDungeonRoute: vi.fn((json) => {
                shownRoute = json;
            }),
        };
        globalThis.getState = () => ({getMapContext: () => mapContext});
        globalThis.Cookies = {set: vi.fn()};
        globalThis.cookieDefaultAttributes = {path: '/'};

        document.body.innerHTML = '<div id="dungeonroute_search_routes_container"></div>';

        sidebar = new CommonMapsDungeonroutesearchsidebar(
            'sidebar', 'common/maps/dungeonroutesearchsidebar', Object.assign({}, OPTIONS),
        );
    });

    afterEach(() => {
        globalThis.$        = previousJquery;
        globalThis.getState = previousGetState;
        document.body.innerHTML = '';
    });

    /**
     * Answers the most recent map context request.
     * @param {string} publicKey
     */
    function respondWithMapContext(publicKey) {
        ajaxCalls[ajaxCalls.length - 1].success({publicKey: publicKey});
    }

    /**
     * @param {string} publicKey
     * @returns {jQuery}
     */
    function row(publicKey) {
        return jQuery(`.route_picker_row[data-public-key="${publicKey}"]`);
    }

    /**
     * Activates the sidebar on a page whose Enabled/Disabled toggle starts in the given state.
     * @param {boolean} enabled
     */
    function activateWithToggle(enabled) {
        jQuery('body').append(`<input id="dungeonroute_search_toggle" type="checkbox" ${enabled ? 'checked' : ''}>`);
        vi.spyOn(SearchInlineBase.prototype, 'activate').mockImplementation(() => {
        });
        vi.spyOn(sidebar, '_search').mockImplementation(() => {
        });
        globalThis.getEnemyMapObjectGroup = () => ({});
        globalThis.DungeonRouteSearchEnemySelection = class {
            register() {
            }
        };
        const dungeonMap = {setMapState: vi.fn()};
        globalThis.getState = () => ({getMapContext: () => mapContext, getDungeonMap: () => dungeonMap});
        sidebar.sidebar = {activate: vi.fn()};

        sidebar.activate();
    }

    it('_renderSearchResults_givenRoutes_rendersAPickerRowWithARadioPerRoute', () => {
        // Arrange
        const rows = [route('a'), route('b')];

        // Act
        sidebar._renderSearchResults(rows);

        // Assert
        const $rows = jQuery('.search_results .route_picker_row');
        expect($rows.length).toBe(2);
        expect($rows.first().find('.route_picker_title').text()).toBe('Route a');
        expect($rows.first().find('.route_picker_dungeon').text()).toBe('Ara-Kara');
        const $inputs = $rows.find('.route_picker_checkbox');
        expect($inputs.toArray().map(input => input.type)).toEqual(['radio', 'radio']);
        expect($inputs.toArray().map(input => input.name)).toEqual(['dungeonroute_search_route', 'dungeonroute_search_route']);
    });

    it('_renderSearchResults_givenRoutes_linksEachRowToItsRoutePageOutsideTheRadiosLabel', () => {
        // Arrange
        const rows = [route('a'), route('b')];

        // Act
        sidebar._renderSearchResults(rows);

        // Assert
        const $link = row('b').find('.route_picker_view_link');
        expect($link.length).toBe(1);
        expect($link.attr('href')).toBe('https://keystone.guru/route/arakara/b/route-b');
        expect($link.attr('target')).toBe('_blank');
        expect($link.attr('title')).toBe('Open route in a new tab');
        expect($link.closest('label').length).toBe(0);
    });

    it('_renderSearchResults_givenARouteWithoutAUrl_rendersNoLinkForThatRow', () => {
        // Arrange
        const withoutUrl = route('b');
        delete withoutUrl.url;

        // Act
        sidebar._renderSearchResults([route('a'), withoutUrl]);

        // Assert
        expect(row('a').find('.route_picker_view_link').length).toBe(1);
        expect(row('b').find('.route_picker_view_link').length).toBe(0);
    });

    it('_renderSearchResults_givenNull_saysNothingWasFoundAndClearsTheShownRoute', () => {
        // Arrange
        mapContext.setDungeonRoute({publicKey: 'a'});

        // Act
        sidebar._renderSearchResults(null);

        // Assert
        expect(jQuery('#dungeonroute_search_routes_container h5').text()).toBe('No search results found');
        expect(jQuery('.route_picker_row').length).toBe(0);
        expect(mapContext.getDungeonRoute()).toBeNull();
    });

    it('clickingARow_givenNoShownRoute_loadsAndSelectsThatRoute', () => {
        // Arrange
        sidebar._renderSearchResults([route('a'), route('b')]);

        // Act
        row('b').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('b');

        // Assert
        expect(ajaxCalls[ajaxCalls.length - 1].url).toBe('/ajax/dungeonroute/b/mapcontext');
        expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'b'});
        expect(row('b').hasClass('route_picker_row_selected')).toBe(true);
        expect(row('b').find('.route_picker_checkbox').prop('checked')).toBe(true);
        expect(row('a').hasClass('route_picker_row_selected')).toBe(false);
    });

    it('clickingARow_givenThatRouteIsShown_unselectsIt', () => {
        // Arrange
        sidebar._renderSearchResults([route('a')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('a');

        // Act
        row('a').find('.route_picker_checkbox').trigger('click');

        // Assert
        expect(mapContext.getDungeonRoute()).toBeNull();
        expect(row('a').hasClass('route_picker_row_selected')).toBe(false);
        expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(false);
    });

    it('_renderSearchResults_givenTheShownRouteIsListedAgain_keepsItSelected', () => {
        // Arrange
        sidebar._renderSearchResults([route('a'), route('b')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('a');
        const requestCount = ajaxCalls.length;

        // Act
        sidebar._renderSearchResults([route('b'), route('a')]);

        // Assert
        expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'a'});
        expect(row('a').hasClass('route_picker_row_selected')).toBe(true);
        expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(true);
        // The route's map context is cached, so it is not fetched again
        expect(ajaxCalls.length).toBe(requestCount);
    });

    it('changingTheToggle_givenAShownRouteAndSwitchedOff_hidesItFromTheMapButKeepsThePick', () => {
        // Arrange
        activateWithToggle(true);
        sidebar._renderSearchResults([route('a')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('a');

        // Act
        jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');

        // Assert
        expect(mapContext.getDungeonRoute()).toBeNull();
        expect(row('a').hasClass('route_picker_row_selected')).toBe(true);
        expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(true);
        expect(Cookies.set).toHaveBeenLastCalledWith('dungeonroute_search_enabled', '0', {path: '/'});
    });

    it('changingTheToggle_givenAPickedRouteAndSwitchedBackOn_showsThePickedRouteAgain', () => {
        // Arrange
        activateWithToggle(true);
        sidebar._renderSearchResults([route('a'), route('b')]);
        row('b').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('b');
        jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');
        const requestCount = ajaxCalls.length;

        // Act
        jQuery('#dungeonroute_search_toggle').prop('checked', true).trigger('change');

        // Assert
        expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'b'});
        expect(ajaxCalls.length).toBe(requestCount);
        expect(Cookies.set).toHaveBeenLastCalledWith('dungeonroute_search_enabled', '1', {path: '/'});
    });

    it('clickingARow_givenTheToggleStartedOff_picksTheRouteWithoutShowingIt', () => {
        // Arrange
        activateWithToggle(false);
        sidebar._renderSearchResults([route('a')]);

        // Act
        row('a').find('.route_picker_checkbox').trigger('click');

        // Assert
        expect(row('a').hasClass('route_picker_row_selected')).toBe(true);
        expect(ajaxCalls.length).toBe(0);
        expect(mapContext.getDungeonRoute()).toBeNull();
    });

    it('changingTheToggle_givenNoPickedRoute_leavesTheMapAlone', () => {
        // Arrange
        activateWithToggle(true);
        sidebar._renderSearchResults([route('a')]);
        mapContext.setDungeonRoute.mockClear();

        // Act
        jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');
        jQuery('#dungeonroute_search_toggle').prop('checked', true).trigger('change');

        // Assert
        expect(mapContext.setDungeonRoute).not.toHaveBeenCalled();
        expect(ajaxCalls.length).toBe(0);
    });

    it('respondingWithARoute_givenTheToggleSwitchedOffWhileItLoaded_doesNotShowIt', () => {
        // Arrange
        activateWithToggle(true);
        sidebar._renderSearchResults([route('a')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');

        // Act
        respondWithMapContext('a');

        // Assert
        expect(mapContext.getDungeonRoute()).toBeNull();
    });

    it('respondingWithARoute_givenAnotherRoutePickedWhileItLoaded_showsOnlyTheLatestPick', () => {
        // Arrange
        sidebar._renderSearchResults([route('a'), route('b')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        const routeARequest = ajaxCalls[ajaxCalls.length - 1];
        row('b').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('b');

        // Act
        routeARequest.success({publicKey: 'a'});

        // Assert
        expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'b'});
        expect(row('b').hasClass('route_picker_row_selected')).toBe(true);
    });

    it('_search_givenStillInitializing_doesNotSearch', () => {
        // Arrange
        const baseSearch = vi.spyOn(SearchInlineBase.prototype, '_search').mockImplementation(() => {
        });

        // Act
        sidebar._search();

        // Assert
        expect(baseSearch).not.toHaveBeenCalled();
    });

    it.each([
        [200, 1],
        [204, 0],
    ])('_search_givenResponseStatus%s_rendersTheRowsOnlyForA200', (status, expectedRowCount) => {
        // Arrange
        const baseSearch = vi.spyOn(SearchInlineBase.prototype, '_search').mockImplementation(() => {
        });
        sidebar.initializing = false;
        sidebar._search();
        const [options, queryParameters, blacklist] = baseSearch.mock.calls[0];

        // Act
        options.success([route('a')], 'success', {status: status});

        // Assert
        expect(baseSearch).toHaveBeenCalledTimes(1);
        expect(queryParameters).toEqual({});
        expect(blacklist).toEqual(['dungeonId']);
        expect(jQuery('.route_picker_row').length).toBe(expectedRowCount);
    });

    it('_toggleEnemy_givenRepeatedToggles_cyclesFromNormalToIncludedToExcludedAndBack', () => {
        // Arrange
        const enemy = {
            included: false,
            excluded: false,
            isIncluded() {
                return this.included;
            },
            setIncluded(included) {
                this.included = included;
            },
            isExcluded() {
                return this.excluded;
            },
            setExcluded(excluded) {
                this.excluded = excluded;
            },
        };
        const states = [];

        // Act
        for (let i = 0; i < 3; i++) {
            sidebar._toggleEnemy(enemy);
            states.push({included: enemy.included, excluded: enemy.excluded});
        }

        // Assert
        expect(states).toEqual([
            {included: true, excluded: false},
            {included: false, excluded: true},
            {included: false, excluded: false},
        ]);
    });

    it.each([
        [false, ['selected', 'same pack']],
        [true, ['selected']],
    ])('_enemySelected_givenIgnorePackBuddies%s_togglesTheEnemyAndOnlyItsOwnPackBuddies', (ignorePackBuddies, expectedToggled) => {
        // Arrange
        globalThis.Enemy = class {};
        const samePackBuddy  = {name: 'same pack', enemy_pack_id: 5};
        const otherPackEnemy = {name: 'other pack', enemy_pack_id: 6};
        const enemy          = Object.assign(new Enemy(), {
            name:            'selected',
            enemy_pack_id:   5,
            getPackBuddies: () => [samePackBuddy, otherPackEnemy],
        });
        const toggled = [];
        vi.spyOn(sidebar, '_toggleEnemy').mockImplementation((toggledEnemy) => toggled.push(toggledEnemy.name));

        // Act
        sidebar._enemySelected({data: {enemy: enemy, ignorePackBuddies: ignorePackBuddies}});

        // Assert
        expect(toggled.sort()).toEqual([...expectedToggled].sort());
    });

    describe('with several routes shown together', () => {
        let manager;
        let warnings;

        beforeEach(() => {
            globalThis.RouteOverlayManager = FakeRouteOverlayManager;
            globalThis.c = {map: {routeOverlay: {slots: [{}, {}, {}, {}, {}]}}};
            warnings = [];
            globalThis.showWarningNotification = (message) => warnings.push(message);

            sidebar = new CommonMapsDungeonroutesearchsidebar(
                'sidebar', 'common/maps/dungeonroutesearchsidebar',
                Object.assign({}, OPTIONS, {routeCompare: ROUTE_COMPARE}),
            );
            jQuery('body').append('<a id="dungeonroute_search_compare_link" href="#" hidden></a>');
            activateWithToggle(true);
            manager = sidebar.routeOverlayManager;
        });

        /**
         * Ticks a row's checkbox and answers its map context request, if it made one.
         * @param {string} publicKey
         */
        function tick(publicKey) {
            const requestCount = ajaxCalls.length;
            row(publicKey).find('.route_picker_checkbox').trigger('click');
            if (ajaxCalls.length > requestCount) {
                respondWithMapContext(publicKey);
            }
        }

        it('activate_givenRouteCompare_hangsADisabledManagerOnTheMap', () => {
            // Assert
            expect(manager).toBeInstanceOf(FakeRouteOverlayManager);
            expect(manager.maxRoutes).toBe(5);
            expect(manager.enabled).toBe(false);
            expect(getState().getDungeonMap().routeOverlayManager).toBe(manager);
        });

        it('_renderSearchResults_givenRoutes_rendersACheckboxPerRoute', () => {
            // Act
            sidebar._renderSearchResults([route('a'), route('b')]);

            // Assert
            const $inputs = jQuery('.route_picker_row .route_picker_checkbox');
            expect($inputs.toArray().map(input => input.type)).toEqual(['checkbox', 'checkbox']);
            expect($inputs.toArray().map(input => input.disabled)).toEqual([false, false]);
        });

        it('_renderSearchResults_givenARouteOnAnotherMappingVersion_disablesItWithTheReason', () => {
            // Arrange
            const otherVersion = Object.assign(route('b'), {mapping_version_id: 6});

            // Act
            sidebar._renderSearchResults([route('a'), otherVersion]);

            // Assert
            expect(row('b').find('.route_picker_checkbox').prop('disabled')).toBe(true);
            expect(row('b').attr('title')).toBe('Another map version');
            expect(row('b').hasClass('route_picker_row_disabled')).toBe(true);
            expect(row('a').attr('title')).toBeUndefined();
        });

        it('clickingARow_givenItIsOnAnotherMappingVersion_loadsNothing', () => {
            // Arrange
            sidebar._renderSearchResults([Object.assign(route('a'), {mapping_version_id: 6})]);

            // Act
            row('a').find('.route_picker_checkbox').trigger('click');

            // Assert
            expect(ajaxCalls.length).toBe(0);
            expect(sidebar.selectedPublicKeys).toEqual([]);
        });

        it('clickingOneRow_givenNothingShown_showsItAsTheMapsOwnRoute', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);

            // Act
            tick('a');

            // Assert
            expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'a'});
            expect(manager.getShownPublicKeys()).toEqual([]);
            expect(row('a').hasClass('route_picker_row_selected')).toBe(true);
            expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(true);
        });

        it('clickingASecondRow_givenOneShown_showsBothAsOverlaysInsteadOfTheMapsOwnRoute', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');

            // Act
            tick('b');

            // Assert
            expect(mapContext.getDungeonRoute()).toBeNull();
            expect(manager.getShownPublicKeys()).toEqual(['a', 'b']);
            expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(true);
            expect(row('b').find('.route_picker_checkbox').prop('checked')).toBe(true);
        });

        it('unticking_givenTwoShown_showsTheOtherAsTheMapsOwnRouteAgain', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');
            tick('b');
            const requestCount = ajaxCalls.length;

            // Act
            tick('a');

            // Assert
            expect(mapContext.getDungeonRoute()).toEqual({publicKey: 'b'});
            expect(manager.getShownPublicKeys()).toEqual([]);
            expect(manager.has('a')).toBe(false);
            expect(row('a').find('.route_picker_checkbox').prop('checked')).toBe(false);
            expect(ajaxCalls.length).toBe(requestCount);
        });

        it('clickingASixthRow_givenFiveShown_refusesItWithANotice', () => {
            // Arrange
            const keys = ['a', 'b', 'c', 'd', 'e', 'f'];
            sidebar._renderSearchResults(keys.map(route));
            keys.slice(0, 5).forEach(tick);
            const requestCount = ajaxCalls.length;

            // Act
            row('f').find('.route_picker_checkbox').trigger('click');

            // Assert
            expect(warnings).toEqual(['At most 5 routes']);
            expect(row('f').find('.route_picker_checkbox').prop('checked')).toBe(false);
            expect(row('f').hasClass('route_picker_row_selected')).toBe(false);
            expect(ajaxCalls.length).toBe(requestCount);
            expect(manager.getShownPublicKeys()).toEqual(['a', 'b', 'c', 'd', 'e']);
        });

        it('clickingARow_givenFourShown_acceptsTheFifth', () => {
            // Arrange
            const keys = ['a', 'b', 'c', 'd', 'e'];
            sidebar._renderSearchResults(keys.map(route));
            keys.slice(0, 4).forEach(tick);

            // Act
            tick('e');

            // Assert
            expect(warnings).toEqual([]);
            expect(manager.getShownPublicKeys()).toEqual(keys);
        });

        it('changingTheToggle_givenTwoShownAndSwitchedOff_takesThemOffTheMapButKeepsThePicks', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');
            tick('b');

            // Act
            jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');

            // Assert
            expect(manager.getShownPublicKeys()).toEqual([]);
            expect(mapContext.getDungeonRoute()).toBeNull();
            expect(sidebar.selectedPublicKeys).toEqual(['a', 'b']);
            expect(row('b').find('.route_picker_checkbox').prop('checked')).toBe(true);
        });

        it('changingTheToggle_givenTwoPickedAndSwitchedBackOn_showsThemAgainWithoutFetching', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');
            tick('b');
            jQuery('#dungeonroute_search_toggle').prop('checked', false).trigger('change');
            const requestCount = ajaxCalls.length;

            // Act
            jQuery('#dungeonroute_search_toggle').prop('checked', true).trigger('change');

            // Assert
            expect(manager.getShownPublicKeys()).toEqual(['a', 'b']);
            expect(ajaxCalls.length).toBe(requestCount);
        });

        it('_renderSearchResults_givenAPickedRouteNoLongerListed_dropsItFromTheMap', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b'), route('c')]);
            tick('a');
            tick('b');
            tick('c');

            // Act
            sidebar._renderSearchResults([route('a'), route('c')]);

            // Assert
            expect(sidebar.selectedPublicKeys).toEqual(['a', 'c']);
            expect(manager.getShownPublicKeys()).toEqual(['a', 'c']);
            expect(row('c').find('.route_picker_checkbox').prop('checked')).toBe(true);
        });

        it('_renderSearchResults_givenNull_clearsEveryPick', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');
            tick('b');

            // Act
            sidebar._renderSearchResults(null);

            // Assert
            expect(sidebar.selectedPublicKeys).toEqual([]);
            expect(manager.routes).toEqual([]);
            expect(mapContext.getDungeonRoute()).toBeNull();
        });

        it('respondingWithARoute_givenTwoRequestedAtOnce_fetchesEachOnceAndShowsBoth', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            row('a').find('.route_picker_checkbox').trigger('click');
            const routeARequest = ajaxCalls[ajaxCalls.length - 1];
            row('b').find('.route_picker_checkbox').trigger('click');
            const routeBRequest = ajaxCalls[ajaxCalls.length - 1];

            // Act
            routeBRequest.success({publicKey: 'b'});
            routeARequest.success({publicKey: 'a'});

            // Assert
            expect(ajaxCalls.map(call => call.url)).toEqual([
                '/ajax/dungeonroute/a/mapcontext',
                '/ajax/dungeonroute/b/mapcontext',
            ]);
            expect(manager.getShownPublicKeys().sort()).toEqual(['a', 'b']);
            expect(mapContext.getDungeonRoute()).toBeNull();
        });

        it('compareLink_givenOneTickedRoute_staysHidden', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);

            // Act
            tick('a');

            // Assert
            expect(jQuery('#dungeonroute_search_compare_link').prop('hidden')).toBe(true);
        });

        it('compareLink_givenTwoTickedRoutes_pointsAtTheirComparePage', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);

            // Act
            tick('a');
            tick('b');

            // Assert
            const $link = jQuery('#dungeonroute_search_compare_link');
            expect($link.prop('hidden')).toBe(false);
            expect($link.attr('href')).toBe('https://keystone.guru/compare/arakara/a,b');
        });

        it('compareLink_givenARouteTickedIntoAFreedSlot_listsTheRoutesInSlotOrder', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b'), route('c'), route('d')]);
            tick('a');
            tick('b');
            tick('c');
            tick('a');

            // Act
            tick('d');

            // Assert
            expect(jQuery('#dungeonroute_search_compare_link').attr('href')).toBe('https://keystone.guru/compare/arakara/d,b,c');
        });

        it('compareLink_givenATickedRouteStillLoading_listsItLast', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b'), route('c'), route('d')]);
            tick('a');
            tick('b');
            tick('c');
            tick('a');

            // Act
            row('d').find('.route_picker_checkbox').trigger('click');

            // Assert
            expect(jQuery('#dungeonroute_search_compare_link').attr('href')).toBe('https://keystone.guru/compare/arakara/b,c,d');
        });

        it('compareLink_givenARouteSwitchedOffInTheLegend_namesItAsHidden', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b'), route('c')]);
            tick('a');
            tick('b');
            tick('c');

            // Act
            manager.setVisible('b', false);

            // Assert
            expect(jQuery('#dungeonroute_search_compare_link').attr('href')).toBe('https://keystone.guru/compare/arakara/a,b,c?hidden=b');
        });

        it('compareLink_givenUntickedBackToOneRoute_hidesAgain', () => {
            // Arrange
            sidebar._renderSearchResults([route('a'), route('b')]);
            tick('a');
            tick('b');

            // Act
            tick('b');

            // Assert
            expect(jQuery('#dungeonroute_search_compare_link').prop('hidden')).toBe(true);
        });

        it('cleanup_givenRouteCompare_stopsFollowingTheManager', () => {
            // Act
            sidebar.cleanup();

            // Assert
            expect(manager.listeners).toEqual([]);
        });
    });

    it('_renderSearchResults_givenTheShownRouteIsNoLongerListed_clearsTheShownRoute', () => {
        // Arrange
        sidebar._renderSearchResults([route('a')]);
        row('a').find('.route_picker_checkbox').trigger('click');
        respondWithMapContext('a');

        // Act
        sidebar._renderSearchResults([route('b')]);

        // Assert
        expect(mapContext.getDungeonRoute()).toBeNull();
        expect(jQuery('.route_picker_row_selected').length).toBe(0);
    });
});
