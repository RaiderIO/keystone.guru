import {CommonMapsDungeonroutecompare} from './dungeonroutecompare.js';
const {signalsOf} = require('../../../../test/signals');
// ---------------------------------------------------------------------------
// `dungeonroutecompare.js` is concatenated into a bundle in the browser and references its collaborators as bare
// globals, so they must be on `globalThis` before the class body is evaluated.
//
// The RouteOverlayManager is a fake that keeps the contract the class relies on: routes in slot order, visibility and
// the `routeoverlaymanager:changed` signal.
// ---------------------------------------------------------------------------

class FakeRouteOverlayManager {
    static SIGNALS = signalsOf('RouteOverlayManager');

    constructor(map, maxRoutes) {
        this.map       = map;
        this.maxRoutes = maxRoutes;
        this.routes    = [];
        this.hidden    = [];
        this.listeners = [];
        this.differences = false;
    }

    setDifferences(differences) {
        this.differences = differences;
        this._changed('differences');
    }

    register(name, listener, fn) {
        this.listeners.push({name, listener, fn});
    }

    unregister(name, listener) {
        this.listeners = this.listeners.filter(entry => entry.name !== name || entry.listener !== listener);
    }

    add(dungeonRoute) {
        this.routes.push(dungeonRoute);
        this._changed('added');
    }

    setVisible(publicKey, visible) {
        this.hidden = this.hidden.filter(hiddenPublicKey => hiddenPublicKey !== publicKey).concat(visible ? [] : [publicKey]);
        this._changed('visibility');
    }

    setEmphasis() {
        this._changed('emphasis');
    }

    getOverlays() {
        return this.routes.map(dungeonRoute => ({
            getPublicKey: () => dungeonRoute.publicKey,
            isVisible:    () => !this.hidden.includes(dungeonRoute.publicKey),
        }));
    }

    _changed(change) {
        this.listeners
            .filter(entry => entry.name === 'routeoverlaymanager:changed')
            .forEach(entry => entry.fn({data: {change: change}}));
    }
}

const OPTIONS = {
    maxRoutes:            5,
    hiddenPublicKeys:     [],
    hiddenQueryParameter: 'hidden',
};

describe('CommonMapsDungeonRouteCompare', () => {
    let previousGetState;
    let dungeonMap;
    let dungeonRoutes;

    beforeEach(() => {
        previousGetState               = globalThis.getState;
        vi.spyOn(CommonMapsDungeonroutecompare.prototype, '_createRouteOverlayManager')
            .mockImplementation((map, maxRoutes) => new FakeRouteOverlayManager(map, maxRoutes));
        dungeonMap                     = {routeOverlayManager: null};
        dungeonRoutes                  = [{publicKey: 'a'}, {publicKey: 'b'}, {publicKey: 'c'}];
        globalThis.getState            = () => ({
            getDungeonMap: () => dungeonMap,
            getMapContext: () => ({getDungeonRoutes: () => dungeonRoutes}),
        });
        history.replaceState(null, '', '/compare/arakara/a,b,c/1?z=3');
    });

    afterEach(() => {
        globalThis.getState = previousGetState;
    });

    /**
     * @param {Object} options
     * @returns {CommonMapsDungeonRouteCompare}
     */
    function activate(options = {}) {
        let code = new CommonMapsDungeonRouteCompare('compare', 'common/maps/dungeonroutecompare', Object.assign({}, OPTIONS, options));
        code.activate();

        return code;
    }

    it('activate_givenRoutes_addsEachToAManagerItHangsOnTheMap', () => {
        // Act
        let code = activate();

        // Assert
        let manager = code.getRouteOverlayManager();
        expect(manager).toBeInstanceOf(FakeRouteOverlayManager);
        expect(manager.maxRoutes).toBe(5);
        expect(dungeonMap.routeOverlayManager).toBe(manager);
        expect(manager.routes.map(dungeonRoute => dungeonRoute.publicKey)).toEqual(['a', 'b', 'c']);
    });

    it('activate_givenHiddenPublicKeys_switchesThoseRoutesOff', () => {
        // Act
        let code = activate({hiddenPublicKeys: ['b']});

        // Assert
        let visible = code.getRouteOverlayManager().getOverlays().map(overlay => overlay.isVisible());
        expect(visible).toEqual([true, false, true]);
    });

    it('activate_givenDifferences_showsTheDifferences', () => {
        // Act
        let code = activate({differences: true});

        // Assert
        expect(code.getRouteOverlayManager().differences).toBe(true);
    });

    it('activate_givenNoDifferencesOption_leavesTheDifferencesOff', () => {
        // Act
        let code = activate();

        // Assert
        expect(code.getRouteOverlayManager().differences).toBe(false);
    });

    it('setVisible_givenRoutesSwitchedOff_namesThemInTheUrlKeepingTheRestOfIt', () => {
        // Arrange
        let manager = activate().getRouteOverlayManager();

        // Act
        manager.setVisible('c', false);
        manager.setVisible('a', false);

        // Assert
        expect(window.location.pathname + window.location.search).toBe('/compare/arakara/a,b,c/1?z=3&hidden=a,c');
    });

    it('setVisible_givenEveryRouteSwitchedBackOn_dropsTheParameter', () => {
        // Arrange
        let manager = activate().getRouteOverlayManager();
        manager.setVisible('b', false);

        // Act
        manager.setVisible('b', true);

        // Assert
        expect(window.location.search).toBe('?z=3');
    });

    it('setVisible_givenNoQueryParameter_leavesTheUrlAlone', () => {
        // Arrange
        let manager = activate({hiddenQueryParameter: null}).getRouteOverlayManager();

        // Act
        manager.setVisible('b', false);

        // Assert
        expect(window.location.search).toBe('?z=3');
    });

    it('setEmphasis_givenARouteEmphasised_leavesTheUrlAlone', () => {
        // Arrange
        let manager = activate().getRouteOverlayManager();
        let replaceState = vi.spyOn(history, 'replaceState');

        // Act
        manager.setEmphasis('b');

        // Assert
        expect(replaceState).not.toHaveBeenCalled();
    });

    it('cleanup_givenAnActivatedPage_stopsFollowingTheManager', () => {
        // Arrange
        let code = activate();
        let manager = code.getRouteOverlayManager();

        // Act
        code.cleanup();
        manager.setVisible('b', false);

        // Assert
        expect(window.location.search).toBe('?z=3');
    });

    it('getUrlWithHiddenPublicKeys_givenAnExistingParameter_replacesIt', () => {
        // Act
        let url = CommonMapsDungeonRouteCompare.getUrlWithHiddenPublicKeys(
            'https://keystone.guru/compare/arakara/a,b/1?hidden=a&lat=1', 'hidden', ['b'],
        );

        // Assert
        expect(url).toBe('https://keystone.guru/compare/arakara/a,b/1?hidden=b&lat=1');
    });
});
