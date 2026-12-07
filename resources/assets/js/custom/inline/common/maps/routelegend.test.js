// ---------------------------------------------------------------------------
// `routelegend.js` is concatenated into a bundle in the browser and references its collaborators as bare globals,
// so they must be on `globalThis` before the class body is evaluated.
//
// The legend renders its real handlebars templates into jsdom markup shaped like
// `common/maps/controls/routelegend.blade.php`; the RouteOverlayManager is a fake that keeps the same contract.
// ---------------------------------------------------------------------------

const fs         = require('node:fs');
const path       = require('node:path');
const jQuery     = require('jquery');
const Handlebars = require('handlebars');
const Lang       = require('lang.js');

globalThis.$ = globalThis.jQuery = jQuery;

const {InlineCode}    = require('../../inlinecode');
globalThis.InlineCode = InlineCode;

const {CommonMapsRoutelegend} = require('./routelegend');

const MESSAGES = {
    'en.js': {
        dungeonroute_picker_enemy_forces: ':count/:required enemy forces',
        dungeonroute_picker_pulls_one:    '1 pull',
        dungeonroute_picker_pulls_many:   ':count pulls',
        route_legend_hide_route:          'Hide route :title',
        route_legend_show_route:          'Show route :title',
        route_legend_open_route:          'Open route :title in a new tab',
        route_legend_author:              'by :name',
        route_legend_only_here:           ':count only here',
        route_legend_only_here_title:     'Enemies that none of the other shown routes pull',
    },
};

const OPTIONS = {
    legendSelector:      '#route_legend',
    rowsSelector:        '#route_legend_rows',
    differencesSelector: '#route_legend_differences',
    compact:             false,
};

/**
 * Keeps the RouteOverlayManager contract the legend relies on: legend entries in slot order, visibility, emphasis,
 * differences and the `routeoverlaymanager:changed` signal after each of them.
 */
class FakeRouteOverlayManager {
    constructor(routes) {
        this.routes = routes.map(route => Object.assign({visible: true}, route));
        this.emphasis = null;
        this.differences = false;
        this.listeners = [];
        this.setEmphasis = vi.fn(this.setEmphasis.bind(this));
        this.setVisible = vi.fn(this.setVisible.bind(this));
        this.setDifferences = vi.fn(this.setDifferences.bind(this));
    }

    register(name, listener, fn) {
        this.listeners.push({name, listener, fn});
    }

    unregister(name, listener) {
        this.listeners = this.listeners.filter(entry => entry.name !== name || entry.listener !== listener);
    }

    isEnabled() {
        return true;
    }

    getOverlay(publicKey) {
        let route = this.routes.find(candidate => candidate.publicKey === publicKey);
        return route === undefined ? null : {isVisible: () => route.visible};
    }

    remove(publicKey) {
        this.routes = this.routes.filter(route => route.publicKey !== publicKey);
        this._changed();
    }

    setVisible(publicKey, visible) {
        this.routes.find(route => route.publicKey === publicKey).visible = visible;
        this._changed();
    }

    setEmphasis(publicKey) {
        this.emphasis = publicKey;
        this._changed();
    }

    setDifferences(differences) {
        this.differences = differences;
        this._changed();
    }

    canShowDifferences() {
        return this.routes.filter(route => route.visible).length >= 2;
    }

    isShowingDifferences() {
        return this.differences && this.canShowDifferences();
    }

    getLegendEntries() {
        return this.routes.map(route => ({
            publicKey:     route.publicKey,
            title:         route.title,
            authorName:    route.authorName ?? null,
            pullCount:     route.pullCount ?? 10,
            enemyForces:   route.enemyForces ?? 300,
            url:           route.url ?? null,
            color:         route.color ?? '#56B4E9',
            dashArray:     route.dashArray ?? null,
            visible:       route.visible,
            emphasised:    this.emphasis === route.publicKey,
            onlyHereCount: this.isShowingDifferences() && route.visible ? (route.onlyHere ?? 0) : null,
        }));
    }

    _changed() {
        this.listeners.filter(entry => entry.name === 'routeoverlaymanager:changed').forEach(entry => entry.fn());
    }
}

describe('CommonMapsRoutelegend', () => {
    const templatesDir = path.join(__dirname, '../../../../handlebars');
    let previousGetState;

    beforeEach(() => {
        previousGetState = globalThis.getState;
        globalThis.lang = new Lang({messages: MESSAGES, locale: 'en'});
        globalThis.Handlebars = Handlebars;
        Handlebars.templates = {};
        ['map_route_legend_row', 'map_route_legend_chip', 'map_route_legend_swatch'].forEach((name) => {
            Handlebars.templates[name] = Handlebars.compile(
                fs.readFileSync(path.join(templatesDir, `${name}.handlebars`), 'utf8'),
            );
        });
        globalThis.getState = () => ({
            getDungeonMap: () => ({routeOverlayManager: null}),
            getMapContext: () => ({getEnemyForcesRequired: () => 400}),
        });

        document.body.innerHTML = `
            <section id="route_legend" hidden>
                <input id="route_legend_differences" type="checkbox" role="switch" disabled>
                <ul id="route_legend_rows"></ul>
            </section>`;
    });

    afterEach(() => {
        globalThis.getState = previousGetState;
        document.body.innerHTML = '';
    });

    /**
     * @param {Object[]} routes
     * @param {Object} options
     * @returns {{legend: CommonMapsRoutelegend, manager: FakeRouteOverlayManager}}
     */
    function createLegend(routes, options = {}) {
        let manager = new FakeRouteOverlayManager(routes);
        let legend = new CommonMapsRoutelegend('id', 'common/maps/routelegend', Object.assign({}, OPTIONS, options));
        legend.activate();
        legend.setRouteOverlayManager(manager);
        return {legend, manager};
    }

    const TWO_ROUTES = [
        {publicKey: 'aaa', title: 'Safe route', authorName: 'Wotuu', pullCount: 12, enemyForces: 450, url: '/route/aaa', color: '#56B4E9', dashArray: null},
        {publicKey: 'bbb', title: 'Fast route', pullCount: 1, enemyForces: 410, color: '#F0E442', dashArray: '6 4'},
    ];

    function $row(publicKey) {
        return $(`#route_legend_rows [data-public-key="${publicKey}"]`);
    }

    test('refresh_givenTwoRoutes_rendersARowPerRouteInSlotOrder', () => {
        // Arrange & Act
        createLegend(TWO_ROUTES);

        // Assert
        expect($('#route_legend').prop('hidden')).toBe(false);
        expect($('#route_legend_rows .route_legend_row').map((i, el) => $(el).attr('data-public-key')).get()).toEqual(['aaa', 'bbb']);
        expect($row('aaa').find('.route_legend_title').text()).toBe('Safe route');
        expect($row('aaa').find('.route_legend_author').text()).toBe('by Wotuu');
        expect($row('aaa').find('.route_legend_pulls').text()).toBe('12 pulls');
        expect($row('aaa').find('.route_legend_forces').text()).toBe('112.5%');
        expect($row('aaa').find('.route_legend_forces').attr('title')).toBe('450/400 enemy forces');
        expect($row('aaa').find('.route_legend_link').attr('href')).toBe('/route/aaa');
        expect($row('bbb').find('.route_legend_author').length).toBe(0);
        expect($row('bbb').find('.route_legend_pulls').text()).toBe('1 pull');
        expect($row('bbb').find('.route_legend_link').length).toBe(0);
        expect($row('bbb').find('.route_legend_stroke line').attr('stroke')).toBe('#F0E442');
        expect($row('bbb').find('.route_legend_stroke line').attr('stroke-dasharray')).toBe('6 4');
    });

    test('refresh_givenNoRoutes_hidesTheLegend', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);

        // Act
        manager.remove('aaa');
        manager.remove('bbb');

        // Assert
        expect($('#route_legend').prop('hidden')).toBe(true);
        expect($('#route_legend_rows .route_legend_row').length).toBe(0);
    });

    test('refresh_givenARouteRemovedFromTheManager_dropsItsRow', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);

        // Act
        manager.remove('aaa');

        // Assert
        expect($('#route_legend_rows .route_legend_row').map((i, el) => $(el).attr('data-public-key')).get()).toEqual(['bbb']);
    });

    test('swatchClick_givenAShownRoute_hidesItAndRelabelsTheSwatch', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        let $swatch = $row('aaa').find('.route_legend_swatch');
        expect($swatch.attr('aria-label')).toBe('Hide route Safe route');

        // Act
        $swatch.trigger('click');

        // Assert
        expect(manager.setVisible).toHaveBeenCalledWith('aaa', false);
        let $after = $row('aaa').find('.route_legend_swatch');
        expect($after.attr('aria-pressed')).toBe('false');
        expect($after.attr('aria-label')).toBe('Show route Safe route');
        expect($row('aaa').hasClass('route_legend_row_hidden')).toBe(true);
        expect($row('bbb').hasClass('route_legend_row_hidden')).toBe(false);
    });

    test('swatchClick_givenAHiddenRoute_showsIt', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        manager.setVisible('aaa', false);

        // Act
        $row('aaa').find('.route_legend_swatch').trigger('click');

        // Assert
        expect(manager.setVisible).toHaveBeenLastCalledWith('aaa', true);
        expect($row('aaa').find('.route_legend_swatch').attr('aria-pressed')).toBe('true');
    });

    test('swatchClick_givenTheSwatchHasTheFocus_keepsTheFocusOnIt', () => {
        // Arrange
        createLegend(TWO_ROUTES);
        let swatch = $row('bbb').find('.route_legend_swatch')[0];
        swatch.focus();

        // Act
        $(swatch).trigger('click');

        // Assert
        expect(document.activeElement).toBe(swatch);
    });

    test('mouseenter_givenARow_emphasisesItsRouteUntilThePointerLeaves', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);

        // Act
        $row('bbb').trigger('mouseenter');

        // Assert
        expect(manager.setEmphasis).toHaveBeenLastCalledWith('bbb');
        expect($row('bbb').hasClass('route_legend_row_emphasised')).toBe(true);
        expect($row('aaa').hasClass('route_legend_row_emphasised')).toBe(false);

        // Act
        $row('bbb').trigger('mouseleave');

        // Assert
        expect(manager.setEmphasis).toHaveBeenLastCalledWith(null);
        expect($row('bbb').hasClass('route_legend_row_emphasised')).toBe(false);
    });

    test('focusin_givenKeyboardFocusOnARow_emphasisesItsRouteUntilTheFocusLeavesTheRow', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        vi.spyOn(CommonMapsRoutelegend, '_isKeyboardFocus').mockReturnValue(true);
        let $swatch = $row('aaa').find('.route_legend_swatch');
        let $link = $row('aaa').find('.route_legend_link');

        // Act
        $swatch.trigger('focus');

        // Assert
        expect(manager.setEmphasis).toHaveBeenLastCalledWith('aaa');

        // Act
        $link.trigger('focus');

        // Assert
        expect(manager.setEmphasis).not.toHaveBeenCalledWith(null);
        expect(manager.emphasis).toBe('aaa');

        // Act
        $row('bbb').find('.route_legend_swatch').trigger('focus');

        // Assert
        expect(manager.emphasis).toBe('bbb');

        // Act
        $row('bbb').find('.route_legend_swatch').trigger('blur');

        // Assert
        expect(manager.setEmphasis).toHaveBeenLastCalledWith(null);
    });

    test('focusin_givenPointerFocusOnARow_leavesTheEmphasisAlone', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        vi.spyOn(CommonMapsRoutelegend, '_isKeyboardFocus').mockReturnValue(false);

        // Act
        $row('aaa').find('.route_legend_swatch').trigger('focus');

        // Assert
        expect(manager.setEmphasis).not.toHaveBeenCalled();
        expect(manager.emphasis).toBe(null);
    });

    test('mouseenter_givenAnotherRowHoldsTheKeyboardFocus_emphasisesTheHoveredRoute', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        vi.spyOn(CommonMapsRoutelegend, '_isKeyboardFocus').mockReturnValue(true);
        $row('aaa').find('.route_legend_swatch').trigger('focus');

        // Act
        $row('bbb').trigger('mouseenter');

        // Assert
        expect(manager.emphasis).toBe('bbb');

        // Act
        $row('bbb').trigger('mouseleave');

        // Assert
        expect(manager.emphasis).toBe('aaa');
    });

    test('refresh_givenOneShownRoute_disablesAndUnchecksTheDifferencesSwitch', () => {
        // Arrange
        let {manager} = createLegend(TWO_ROUTES);
        $('#route_legend_differences').prop('checked', true).trigger('change');
        expect($('#route_legend_differences').prop('disabled')).toBe(false);
        expect($('#route_legend_differences').prop('checked')).toBe(true);

        // Act
        manager.setVisible('bbb', false);

        // Assert
        expect($('#route_legend_differences').prop('disabled')).toBe(true);
        expect($('#route_legend_differences').prop('checked')).toBe(false);
    });

    test('differencesChange_givenTheSwitchTurnedOn_showsTheOnlyHereCounts', () => {
        // Arrange
        let routes = [Object.assign({onlyHere: 4}, TWO_ROUTES[0]), Object.assign({onlyHere: 0}, TWO_ROUTES[1])];
        let {manager} = createLegend(routes);
        expect($row('aaa').find('.route_legend_only_here').prop('hidden')).toBe(true);

        // Act
        $('#route_legend_differences').prop('checked', true).trigger('change');

        // Assert
        expect(manager.setDifferences).toHaveBeenCalledWith(true);
        let $some = $row('aaa').find('.route_legend_only_here');
        expect($some.prop('hidden')).toBe(false);
        expect($some.text()).toBe('4 only here');
        expect($some.hasClass('route_legend_only_here_some')).toBe(true);
        let $none = $row('bbb').find('.route_legend_only_here');
        expect($none.prop('hidden')).toBe(false);
        expect($none.text()).toBe('0 only here');
        expect($none.hasClass('route_legend_only_here_some')).toBe(false);
    });

    test('refresh_givenCompact_rendersAChipPerRoute', () => {
        // Arrange & Act
        createLegend(TWO_ROUTES, {compact: true});

        // Assert
        expect($('#route_legend_rows .route_legend_chip').length).toBe(2);
        expect($('#route_legend_rows .route_legend_main').length).toBe(0);
        expect($row('bbb').find('.route_legend_chip_title').text().trim()).toBe('Fast route');
        expect($row('bbb').find('.route_legend_swatch').attr('aria-label')).toBe('Hide route Fast route');
    });

    test('cleanup_givenAManager_stopsFollowingIt', () => {
        // Arrange
        let {legend, manager} = createLegend(TWO_ROUTES);

        // Act
        legend.cleanup();
        manager.remove('aaa');

        // Assert
        expect($('#route_legend_rows .route_legend_row').length).toBe(2);
    });
});
