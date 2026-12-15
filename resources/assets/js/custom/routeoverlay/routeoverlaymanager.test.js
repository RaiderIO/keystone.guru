// RouteOverlayManager over a stand-in RouteOverlay that records its slot, visibility and activity, and a map whose
// enemies record when their ring is refreshed.
import {Signalable} from '../signalable.js';

global.Signalable = Signalable;

class FakeRouteOverlay {
    constructor(map, dungeonRoute, style, active) {
        this.dungeonRoute = dungeonRoute;
        this.style = style;
        this._visible = true;
        this._active = active;
        this._emphasis = null;
        this.cleanedUp = false;
    }

    getPublicKey() {
        return this.dungeonRoute.publicKey;
    }

    getSlot() {
        return this.style.slot;
    }

    getStyle() {
        return this.style;
    }

    getTitle() {
        return this.dungeonRoute.title;
    }

    getAuthorName() {
        return this.dungeonRoute.authorName;
    }

    getUrl() {
        return this.dungeonRoute.url;
    }

    getPullCount() {
        return this.dungeonRoute.killZones.length;
    }

    getEnemyForces() {
        return this.dungeonRoute.enemyForces;
    }

    getEnemyIds() {
        return this.dungeonRoute.enemyIds;
    }

    isVisible() {
        return this._visible;
    }

    isShown() {
        return this._visible && this._active;
    }

    setVisible(visible) {
        this._visible = visible;
    }

    setActive(active) {
        this._active = active;
    }

    getEmphasis() {
        return this._emphasis;
    }

    setEmphasis(emphasis) {
        this._emphasis = emphasis;
    }

    cleanup() {
        this.cleanedUp = true;
        this._active = false;
    }
}

global.RouteOverlay = FakeRouteOverlay;
global.c = {
    map: {
        routeOverlay: {
            slots: [
                {color: '#000000', dashArray: null, chipAngle: 0},
                {color: '#111111', dashArray: '1 1', chipAngle: 10},
                {color: '#222222', dashArray: '2 2', chipAngle: 20},
                {color: '#333333', dashArray: '3 3', chipAngle: 30},
                {color: '#444444', dashArray: '4 4', chipAngle: 40},
            ],
            dimmedRingOpacity: 0.25,
            neutralRingColor: '#888888',
        },
    },
};

const {RouteOverlayManager} = require('./routeoverlaymanager');

/**
 * @returns {{map: Object, refreshed: Number[]}} A map with enemies 1 to 9; enemy 9 has no visual
 */
function makeFakeMap() {
    const refreshed = [];
    const enemies = new Map();
    for (let id = 1; id <= 9; id++) {
        enemies.set(id, {
            id: id,
            visual: id === 9 ? null : {refreshRouteOverlayRing: () => refreshed.push(id)},
        });
    }

    const map = {
        mapObjectGroupManager: {
            getEnemyMapObjectGroup: () => ({findMapObjectById: (id) => enemies.get(id) ?? null}),
        },
    };

    return {map, refreshed};
}

/**
 * @param {String} publicKey
 * @param {Number[]} enemyIds
 * @returns {Object}
 */
function makeRoute(publicKey, enemyIds = []) {
    return {
        publicKey: publicKey,
        title: `Route ${publicKey}`,
        authorName: 'Author',
        url: `https://keystone.guru/route/${publicKey}`,
        enemyForces: 100,
        killZones: [{}, {}],
        enemyIds: enemyIds,
    };
}

/**
 * @param {String} color
 * @returns {RouteOverlayRingArc}
 */
function full(color) {
    return {color: color, opacity: 1};
}

/**
 * @param {String} color
 * @returns {RouteOverlayRingArc}
 */
function dimmed(color) {
    return {color: color, opacity: 0.25};
}

/**
 * @param {RouteOverlayManager} manager
 * @param {String} name
 * @returns {Object[]} The data of every time the manager sends the signal
 */
function recordSignals(manager, name) {
    const received = [];
    manager.register(name, {}, (event) => received.push(event.data));

    return received;
}

describe('RouteOverlayManager slots', () => {
    it('constructor_givenMoreRoutesThanSlots_capsAtTheSlots', () => {
        // Act
        const manager = new RouteOverlayManager(makeFakeMap().map, 9);

        // Assert
        expect(manager.getSlots()).toHaveLength(5);
    });

    it('add_givenRoutes_givesEachTheLowestFreeSlotAndItsStyle', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);

        // Act
        const first = manager.add(makeRoute('a'));
        const second = manager.add(makeRoute('b'));

        // Assert
        expect(first.getStyle()).toEqual({slot: 0, color: '#000000', dashArray: null, chipAngle: 0});
        expect(second.getStyle()).toEqual({slot: 1, color: '#111111', dashArray: '1 1', chipAngle: 10});
        expect(manager.getOverlays()).toEqual([first, second]);
    });

    it('add_afterARemoval_keepsTheOtherRoutesInTheirSlotsAndFillsTheGap', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a'));
        const b = manager.add(makeRoute('b'));
        const c = manager.add(makeRoute('c'));
        manager.remove('b');

        // Act
        const d = manager.add(makeRoute('d'));

        // Assert
        expect(b.cleanedUp).toBe(true);
        expect(c.getSlot()).toBe(2);
        expect(d.getSlot()).toBe(1);
        expect(manager.getOverlays().map(overlay => overlay.getPublicKey())).toEqual(['a', 'd', 'c']);
    });

    it('add_givenTheSameRouteTwice_returnsNull', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a'));

        // Act
        const again = manager.add(makeRoute('a'));

        // Assert
        expect(again).toBeNull();
        expect(manager.getOverlays()).toHaveLength(1);
    });

    it('add_givenEverySlotTaken_returnsNull', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 2);
        manager.add(makeRoute('a'));
        manager.add(makeRoute('b'));

        // Act
        const third = manager.add(makeRoute('c'));

        // Assert
        expect(manager.isFull()).toBe(true);
        expect(third).toBeNull();
        expect(manager.has('c')).toBe(false);
    });

    it('add_whileDisabled_addsTheRouteOffTheMap', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.setEnabled(false);

        // Act
        const overlay = manager.add(makeRoute('a'));

        // Assert
        expect(overlay.isVisible()).toBe(true);
        expect(overlay.isShown()).toBe(false);
    });

    it('remove_givenAnUnknownRoute_returnsFalse', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);

        // Act
        const removed = manager.remove('nope');

        // Assert
        expect(removed).toBe(false);
    });

    it('clear_givenRoutes_removesAndCleansUpEveryOne', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        const overlays = [manager.add(makeRoute('a')), manager.add(makeRoute('b'))];

        // Act
        manager.clear();

        // Assert
        expect(manager.getOverlays()).toEqual([]);
        expect(overlays.map(overlay => overlay.cleanedUp)).toEqual([true, true]);
    });
});

describe('RouteOverlayManager visibility', () => {
    it('setVisible_givenFalse_switchesTheRouteOffAndLeavesItInItsSlot', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        const a = manager.add(makeRoute('a'));
        const b = manager.add(makeRoute('b'));

        // Act
        manager.setVisible('a', false);

        // Assert
        expect(a.isVisible()).toBe(false);
        expect(manager.getVisibleOverlays()).toEqual([b]);
        expect(manager.getOverlays()).toEqual([a, b]);
    });

    it('setEnabled_givenFalseThenTrue_takesEveryRouteOffTheMapAndBackKeepingVisibility', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        const a = manager.add(makeRoute('a'));
        const b = manager.add(makeRoute('b'));
        manager.setVisible('b', false);

        // Act
        manager.setEnabled(false);
        const whileDisabled = [a.isShown(), b.isShown()];
        manager.setEnabled(true);

        // Assert
        expect(whileDisabled).toEqual([false, false]);
        expect([a.isShown(), b.isShown()]).toEqual([true, false]);
        expect(manager.isEnabled()).toBe(true);
    });

    it('getLegendEntries_givenRoutes_describesEachInSlotOrder', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a'));
        manager.add(makeRoute('b'));
        manager.setVisible('b', false);

        // Act
        const entries = manager.getLegendEntries();

        // Assert
        expect(entries).toEqual([
            {
                slot: 0, publicKey: 'a', color: '#000000', dashArray: null, title: 'Route a',
                authorName: 'Author', url: 'https://keystone.guru/route/a', pullCount: 2, enemyForces: 100, visible: true, emphasised: false,
                onlyHereCount: null,
            },
            {
                slot: 1, publicKey: 'b', color: '#111111', dashArray: '1 1', title: 'Route b',
                authorName: 'Author', url: 'https://keystone.guru/route/b', pullCount: 2, enemyForces: 100, visible: false, emphasised: false,
                onlyHereCount: null,
            },
        ]);
    });

    it('getSlots_givenAGap_listsEverySlotWithItsRoute', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 3);
        manager.add(makeRoute('a'));
        const b = manager.add(makeRoute('b'));
        manager.remove('a');

        // Act
        const slots = manager.getSlots();

        // Assert
        expect(slots).toEqual([
            {slot: 0, color: '#000000', dashArray: null, overlay: null},
            {slot: 1, color: '#111111', dashArray: '1 1', overlay: b},
            {slot: 2, color: '#222222', dashArray: '2 2', overlay: null},
        ]);
    });
});

describe('RouteOverlayManager enemy index', () => {
    it('getEnemyRingArcs_givenRoutesSharingAnEnemy_returnsTheirColoursInSlotOrderAtFullStrength', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2, 3]));
        manager.add(makeRoute('c', [2]));

        // Act
        const arcs = [1, 2, 3, 4].map(enemyId => manager.getEnemyRingArcs(enemyId));

        // Assert
        expect(arcs).toEqual([
            [full('#000000')],
            [full('#000000'), full('#111111'), full('#222222')],
            [full('#111111')],
            [],
        ]);
    });

    it('getEnemySlots_givenAHiddenRoute_leavesItOut', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2]));

        // Act
        manager.setVisible('a', false);

        // Assert
        expect(manager.getEnemySlots(1)).toEqual([]);
        expect(manager.getEnemySlots(2)).toEqual([1]);
    });

    it('getEnemySlots_givenTheManagerDisabled_returnsNothing', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));

        // Act
        manager.setEnabled(false);

        // Assert
        expect(manager.getEnemySlots(1)).toEqual([]);
    });

    it('getEnemySlots_givenARouteAddedIntoAnEarlierSlot_keepsThemAscending', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', [1]));
        manager.remove('a');

        // Act
        manager.add(makeRoute('c', [1]));

        // Assert
        expect(manager.getEnemySlots(1)).toEqual([0, 1]);
    });

    it('setVisible_givenARoute_refreshesOnlyTheEnemiesWhoseRingChanged', () => {
        // Arrange
        const {map, refreshed} = makeFakeMap();
        const manager = new RouteOverlayManager(map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2, 3]));
        manager.setVisible('b', false);
        refreshed.length = 0;
        const signals = recordSignals(manager, 'routeoverlaymanager:enemyindexchanged');

        // Act
        manager.setVisible('b', true);

        // Assert
        expect(refreshed.sort()).toEqual([2, 3]);
        expect(signals.map(data => data.enemyIds.sort())).toEqual([[2, 3]]);
    });

    it('remove_givenTheOnlyRoutePullingAnEnemy_refreshesItsRingAway', () => {
        // Arrange
        const {map, refreshed} = makeFakeMap();
        const manager = new RouteOverlayManager(map, 5);
        manager.add(makeRoute('a', [1, 9]));
        refreshed.length = 0;

        // Act
        manager.remove('a');

        // Assert: enemy 9 has no visual, so it is skipped
        expect(refreshed).toEqual([1]);
        expect(manager.getEnemySlots(1)).toEqual([]);
    });

    it('setVisible_givenNoEnemiesChange_sendsNoEnemyIndexSignal', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', []));
        const signals = recordSignals(manager, 'routeoverlaymanager:enemyindexchanged');
        const changes = recordSignals(manager, 'routeoverlaymanager:changed');

        // Act
        manager.setVisible('b', false);

        // Assert
        expect(changes).toHaveLength(1);
        expect(signals).toEqual([]);
    });
});

describe('RouteOverlayManager emphasis', () => {
    /**
     * @param {RouteOverlayManager} manager
     * @returns {(String|null)[]} The emphasis of every route, in slot order
     */
    function emphases(manager) {
        return manager.getOverlays().map(overlay => overlay.getEmphasis());
    }

    it('setEmphasis_givenARoute_emphasisesItAndDimsTheOthersUntilCleared', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a'));
        manager.add(makeRoute('b'));
        manager.add(makeRoute('c'));

        // Act
        manager.setEmphasis('b');
        const whileEmphasised = emphases(manager);
        manager.setEmphasis(null);

        // Assert
        expect(whileEmphasised).toEqual(['dimmed', 'emphasised', 'dimmed']);
        expect(emphases(manager)).toEqual([null, null, null]);
    });

    it('getEnemyRingArcs_givenAnEmphasisedRoute_dimsTheArcsOfTheOthers', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2]));

        // Act
        manager.setEmphasis('b');

        // Assert
        expect(manager.getEnemyRingArcs(1)).toEqual([dimmed('#000000')]);
        expect(manager.getEnemyRingArcs(2)).toEqual([dimmed('#000000'), full('#111111')]);
    });

    it('setEmphasis_givenAHiddenRoute_dimsNothingUntilItIsShown', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', [1]));
        manager.setVisible('b', false);

        // Act
        manager.setEmphasis('b');
        const whileHidden = {emphases: emphases(manager), arcs: manager.getEnemyRingArcs(1)};
        manager.setVisible('b', true);

        // Assert
        expect(whileHidden).toEqual({emphases: [null, null], arcs: [full('#000000')]});
        expect(emphases(manager)).toEqual(['dimmed', 'emphasised']);
    });

    it('remove_givenTheEmphasisedRoute_restoresTheOthers', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', [1]));
        manager.setEmphasis('b');

        // Act
        manager.remove('b');

        // Assert
        expect(emphases(manager)).toEqual([null]);
        expect(manager.getEmphasis()).toBeNull();
        expect(manager.getEnemyRingArcs(1)).toEqual([full('#000000')]);
    });

    it('setEmphasis_givenARoute_refreshesOnlyTheEnemiesWhoseRingChanged', () => {
        // Arrange
        const {map, refreshed} = makeFakeMap();
        const manager = new RouteOverlayManager(map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2, 3]));
        refreshed.length = 0;
        const signals = recordSignals(manager, 'routeoverlaymanager:enemyindexchanged');

        // Act
        manager.setEmphasis('a');

        // Assert: enemy 1 only had a's arc, which stays at full strength
        expect(refreshed.sort()).toEqual([2, 3]);
        expect(signals.map(data => data.enemyIds.sort())).toEqual([[2, 3]]);
    });

    it('getLegendEntries_givenAnEmphasisedRoute_marksItsEntry', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a'));
        manager.add(makeRoute('b'));

        // Act
        manager.setEmphasis('b');

        // Assert
        expect(manager.getLegendEntries().map(entry => entry.emphasised)).toEqual([false, true]);
    });
});

describe('RouteOverlayManager differences', () => {
    it('getEnemyRingArcs_givenTheDifferencesShown_ringsTheEnemiesEveryShownRoutePullsNeutral', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2, 4]));
        manager.add(makeRoute('b', [2, 3, 4]));
        manager.add(makeRoute('c', [4]));
        manager.setVisible('c', false);

        // Act
        manager.setDifferences(true);

        // Assert: the hidden route does not count
        expect([1, 2, 3, 4].map(enemyId => manager.getEnemyRingArcs(enemyId))).toEqual([
            [full('#000000')],
            [full('#888888')],
            [full('#111111')],
            [full('#888888')],
        ]);
        expect(manager.isShowingDifferences()).toBe(true);
    });

    it('getEnemyRingArcs_givenTheDifferencesAndAnEmphasis_keepsTheNeutralRingAndDimsTheRest', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2, 3]));
        manager.setDifferences(true);

        // Act
        manager.setEmphasis('a');

        // Assert
        expect([1, 2, 3].map(enemyId => manager.getEnemyRingArcs(enemyId))).toEqual([
            [full('#000000')],
            [full('#888888')],
            [dimmed('#111111')],
        ]);
    });

    it('setDifferences_givenOneRouteShown_cannotShowThemAndRingsInColour', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', [1]));
        manager.setVisible('b', false);

        // Act
        manager.setDifferences(true);

        // Assert
        expect(manager.isDifferences()).toBe(true);
        expect(manager.canShowDifferences()).toBe(false);
        expect(manager.isShowingDifferences()).toBe(false);
        expect(manager.getEnemyRingArcs(1)).toEqual([full('#000000')]);
    });

    it('getLegendEntries_givenTheDifferencesShown_countsTheEnemiesOnlyEachShownRoutePulls', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2, 3]));
        manager.add(makeRoute('b', [3, 4]));
        manager.add(makeRoute('c', [5, 6]));
        manager.add(makeRoute('d', [7]));
        manager.setVisible('d', false);

        // Act
        manager.setDifferences(true);

        // Assert
        expect(manager.getLegendEntries().map(entry => entry.onlyHereCount)).toEqual([2, 1, 2, null]);
    });

    it('setVisible_givenTheDifferencesShown_refreshesTheEnemiesThatBecomeShared', () => {
        // Arrange
        const {map, refreshed} = makeFakeMap();
        const manager = new RouteOverlayManager(map, 5);
        manager.add(makeRoute('a', [1]));
        manager.add(makeRoute('b', [1]));
        manager.add(makeRoute('c', [2]));
        manager.setDifferences(true);
        refreshed.length = 0;

        // Act
        manager.setVisible('c', false);

        // Assert: enemy 1 is pulled by the same routes as before, but now by every one shown
        expect(refreshed.sort()).toEqual([1, 2]);
        expect(manager.getEnemyRingArcs(1)).toEqual([full('#888888')]);
    });
});

describe('RouteOverlayManager change signals', () => {
    it('changes_givenEveryKindOfChange_signalEachOnce', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        const changes = recordSignals(manager, 'routeoverlaymanager:changed');

        // Act
        const a = manager.add(makeRoute('a'));
        manager.setVisible('a', false);
        manager.setVisible('a', false);
        manager.setEnabled(false);
        manager.setEnabled(false);
        manager.setEmphasis('a');
        manager.setEmphasis('a');
        manager.setDifferences(true);
        manager.setDifferences(true);
        manager.remove('a');

        // Assert
        expect(changes).toEqual([
            {change: 'added', overlay: a},
            {change: 'visibility', overlay: a},
            {change: 'enabled', overlay: null},
            {change: 'emphasis', overlay: a},
            {change: 'differences', overlay: null},
            {change: 'removed', overlay: a},
        ]);
    });
});
