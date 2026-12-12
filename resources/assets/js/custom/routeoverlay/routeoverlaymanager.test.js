// RouteOverlayManager over a stand-in RouteOverlay that records its slot, visibility and activity, and a map whose
// enemies record when their ring is refreshed.
global.Signalable = require('../signalable').Signalable;

class FakeRouteOverlay {
    constructor(map, dungeonRoute, style, active) {
        this.dungeonRoute = dungeonRoute;
        this.style = style;
        this._visible = true;
        this._active = active;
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
 * @param publicKey {String}
 * @param enemyIds {Number[]}
 * @returns {Object}
 */
function makeRoute(publicKey, enemyIds = []) {
    return {
        publicKey: publicKey,
        title: `Route ${publicKey}`,
        authorName: 'Author',
        enemyForces: 100,
        killZones: [{}, {}],
        enemyIds: enemyIds,
    };
}

/**
 * @param manager {RouteOverlayManager}
 * @param name {String}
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
                authorName: 'Author', pullCount: 2, enemyForces: 100, visible: true,
            },
            {
                slot: 1, publicKey: 'b', color: '#111111', dashArray: '1 1', title: 'Route b',
                authorName: 'Author', pullCount: 2, enemyForces: 100, visible: false,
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
    it('getEnemyRingColors_givenRoutesSharingAnEnemy_returnsTheirColoursInSlotOrder', () => {
        // Arrange
        const manager = new RouteOverlayManager(makeFakeMap().map, 5);
        manager.add(makeRoute('a', [1, 2]));
        manager.add(makeRoute('b', [2, 3]));
        manager.add(makeRoute('c', [2]));

        // Act
        const colors = [1, 2, 3, 4].map(enemyId => manager.getEnemyRingColors(enemyId));

        // Assert
        expect(colors).toEqual([['#000000'], ['#000000', '#111111', '#222222'], ['#111111'], []]);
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
        manager.remove('a');

        // Assert
        expect(changes).toEqual([
            {change: 'added', overlay: a},
            {change: 'visibility', overlay: a},
            {change: 'enabled', overlay: null},
            {change: 'removed', overlay: a},
        ]);
    });
});
