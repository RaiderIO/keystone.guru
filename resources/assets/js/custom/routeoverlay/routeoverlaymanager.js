/**
 * @typedef {Object} RouteOverlaySlot
 * @property {Number} slot
 * @property {String} color
 * @property {String|null} dashArray
 * @property {RouteOverlay|null} overlay The route in the slot, if any
 */

/**
 * @typedef {Object} RouteOverlayLegendEntry
 * @property {Number} slot
 * @property {String} publicKey
 * @property {String} color
 * @property {String|null} dashArray
 * @property {String} title
 * @property {String|null} authorName
 * @property {Number} pullCount
 * @property {Number} enemyForces
 * @property {Boolean} visible
 */

/**
 * Holds the routes drawn as overlays on one map, each in a slot that gives it its colour and dash pattern. A route
 * keeps its slot until it is removed, so the colours of the other routes never shift.
 *
 * Keeps an index of which visible routes pull each enemy, from which enemies draw their ring, and rebuilds the
 * enemies whose ring changed.
 *
 * Signals:
 * - routeoverlaymanager:changed {change: 'added'|'removed'|'visibility'|'enabled', overlay: RouteOverlay|null}
 * - routeoverlaymanager:enemyindexchanged {enemyIds: Number[]} the enemies whose ring changed
 */
class RouteOverlayManager extends Signalable {
    /**
     * @param map {DungeonMap}
     * @param maxRoutes {Number} Capped at the number of slots in c.map.routeOverlay.slots
     */
    constructor(map, maxRoutes) {
        super();

        /** @type {DungeonMap} */
        this.map = map;
        this.maxRoutes = Math.min(maxRoutes, c.map.routeOverlay.slots.length);

        /** @type {(RouteOverlay|null)[]} */
        this._slots = new Array(this.maxRoutes).fill(null);
        this._enabled = true;
        /** @type {Map<Number, Number[]>} enemy id -> the slots of the shown routes that pull it, ascending */
        this._enemyIndex = new Map();
    }

    /**
     * @param dungeonRoute {Object} The route's map context
     * @returns {RouteOverlay|null} Null when every slot is taken or the route is already here
     */
    add(dungeonRoute) {
        if (this.has(dungeonRoute.publicKey)) {
            return null;
        }

        let slot = this._slots.indexOf(null);
        if (slot === -1) {
            return null;
        }

        let overlay = new RouteOverlay(this.map, dungeonRoute, this._getStyle(slot), this._enabled);
        this._slots[slot] = overlay;

        this._changed('added', overlay);

        return overlay;
    }

    /**
     * @param publicKey {String}
     * @returns {Boolean} False when the route was not here
     */
    remove(publicKey) {
        let overlay = this.getOverlay(publicKey);
        if (overlay === null) {
            return false;
        }

        this._slots[overlay.getSlot()] = null;
        overlay.cleanup();

        this._changed('removed', overlay);

        return true;
    }

    /**
     * Removes every route.
     */
    clear() {
        let overlays = this.getOverlays();
        for (let i = 0; i < overlays.length; i++) {
            this.remove(overlays[i].getPublicKey());
        }
    }

    /**
     * @param publicKey {String}
     * @returns {Boolean}
     */
    has(publicKey) {
        return this.getOverlay(publicKey) !== null;
    }

    /**
     * @param publicKey {String}
     * @returns {RouteOverlay|null}
     */
    getOverlay(publicKey) {
        return this._slots.find(overlay => overlay !== null && overlay.getPublicKey() === publicKey) ?? null;
    }

    /**
     * @returns {RouteOverlay[]} In slot order
     */
    getOverlays() {
        return this._slots.filter(overlay => overlay !== null);
    }

    /**
     * @returns {RouteOverlay[]} The routes that are switched on, in slot order
     */
    getVisibleOverlays() {
        return this.getOverlays().filter(overlay => overlay.isVisible());
    }

    /**
     * @returns {Boolean}
     */
    isFull() {
        return !this._slots.includes(null);
    }

    /**
     * Switches one route on or off.
     *
     * @param publicKey {String}
     * @param visible {Boolean}
     * @returns {Boolean} False when the route is not here
     */
    setVisible(publicKey, visible) {
        let overlay = this.getOverlay(publicKey);
        if (overlay === null) {
            return false;
        }

        if (overlay.isVisible() !== visible) {
            overlay.setVisible(visible);
            this._changed('visibility', overlay);
        }

        return true;
    }

    /**
     * @returns {Boolean}
     */
    isEnabled() {
        return this._enabled;
    }

    /**
     * Draws the overlays, or takes them all off the map, without touching which routes are here or switched on.
     *
     * @param enabled {Boolean}
     */
    setEnabled(enabled) {
        if (this._enabled === enabled) {
            return;
        }

        this._enabled = enabled;
        let overlays = this.getOverlays();
        for (let i = 0; i < overlays.length; i++) {
            overlays[i].setActive(enabled);
        }

        this._changed('enabled', null);
    }

    /**
     * @returns {RouteOverlaySlot[]} Every slot, taken or not
     */
    getSlots() {
        return this._slots.map((overlay, slot) => {
            let style = this._getStyle(slot);

            return {slot: slot, color: style.color, dashArray: style.dashArray, overlay: overlay};
        });
    }

    /**
     * @returns {RouteOverlayLegendEntry[]} One per route, in slot order
     */
    getLegendEntries() {
        return this.getOverlays().map(overlay => ({
            slot: overlay.getSlot(),
            publicKey: overlay.getPublicKey(),
            color: overlay.getStyle().color,
            dashArray: overlay.getStyle().dashArray,
            title: overlay.getTitle(),
            authorName: overlay.getAuthorName(),
            pullCount: overlay.getPullCount(),
            enemyForces: overlay.getEnemyForces(),
            visible: overlay.isVisible(),
        }));
    }

    /**
     * @param enemyId {Number}
     * @returns {Number[]} The slots of the routes on the map that pull the enemy, ascending
     */
    getEnemySlots(enemyId) {
        return this._enemyIndex.get(enemyId) ?? [];
    }

    /**
     * @param enemyId {Number}
     * @returns {String[]} The colours of the routes on the map that pull the enemy, in slot order
     */
    getEnemyRingColors(enemyId) {
        return this.getEnemySlots(enemyId).map(slot => this._getStyle(slot).color);
    }

    /**
     * @param slot {Number}
     * @returns {RouteOverlayStyle}
     * @private
     */
    _getStyle(slot) {
        let style = c.map.routeOverlay.slots[slot];

        return {slot: slot, color: style.color, dashArray: style.dashArray, chipAngle: style.chipAngle};
    }

    /**
     * @param change {String}
     * @param overlay {RouteOverlay|null}
     * @private
     */
    _changed(change, overlay) {
        this._updateEnemyIndex();
        this.signal('routeoverlaymanager:changed', {change: change, overlay: overlay});
    }

    /**
     * @private
     */
    _updateEnemyIndex() {
        let enemyIndex = new Map();
        let overlays = this.getOverlays().filter(overlay => overlay.isShown());

        for (let i = 0; i < overlays.length; i++) {
            let enemyIds = overlays[i].getEnemyIds();
            for (let j = 0; j < enemyIds.length; j++) {
                let slots = enemyIndex.get(enemyIds[j]);
                if (slots === undefined) {
                    enemyIndex.set(enemyIds[j], [overlays[i].getSlot()]);
                } else {
                    slots.push(overlays[i].getSlot());
                }
            }
        }

        let changedEnemyIds = [];
        for (let [enemyId, slots] of enemyIndex) {
            if (!RouteOverlayManager._areSlotsEqual(this._enemyIndex.get(enemyId) ?? [], slots)) {
                changedEnemyIds.push(enemyId);
            }
        }
        for (let enemyId of this._enemyIndex.keys()) {
            if (!enemyIndex.has(enemyId)) {
                changedEnemyIds.push(enemyId);
            }
        }

        this._enemyIndex = enemyIndex;

        if (changedEnemyIds.length > 0) {
            this._refreshEnemyVisuals(changedEnemyIds);
            this.signal('routeoverlaymanager:enemyindexchanged', {enemyIds: changedEnemyIds});
        }
    }

    /**
     * @param enemyIds {Number[]}
     * @private
     */
    _refreshEnemyVisuals(enemyIds) {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

        for (let i = 0; i < enemyIds.length; i++) {
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyIds[i]);
            if (enemy !== null && enemy.visual !== null) {
                enemy.visual.refreshRouteOverlayRing();
            }
        }
    }

    /**
     * @param a {Number[]}
     * @param b {Number[]}
     * @returns {Boolean}
     * @private
     */
    static _areSlotsEqual(a, b) {
        return a.length === b.length && a.every((slot, i) => slot === b[i]);
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        RouteOverlayManager,
    };
}
