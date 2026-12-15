import {c} from '../constants.js';
import {Signalable} from '../signalable.js';
import {RouteOverlay} from './routeoverlay.js';

/** @typedef {import('./routeoverlay.js').RouteOverlayStyle} RouteOverlayStyle */
/** @typedef {import('./routeoverlayring.js').RouteOverlayRingArc} RouteOverlayRingArc */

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
 * @property {String|null} url The route's own page
 * @property {Number} pullCount
 * @property {Number} enemyForces
 * @property {Boolean} visible
 * @property {Boolean} emphasised
 * @property {Number|null} onlyHereCount How many enemies no other visible route pulls; null while the differences are
 * not shown or the route is not
 */

/**
 * Holds the routes drawn as overlays on one map, each in a slot that gives it its colour and dash pattern. A route
 * keeps its slot until it is removed, so the colours of the other routes never shift.
 *
 * Keeps an index of which visible routes pull each enemy, from which enemies draw their ring, and rebuilds the
 * enemies whose ring changed.
 *
 * One route can be emphasised: the others recede, their ring arcs included. With the differences shown, an enemy every
 * visible route pulls gets a neutral ring instead of their colours.
 *
 * Signals:
 * - routeoverlaymanager:changed {change: 'added'|'removed'|'visibility'|'enabled'|'emphasis'|'differences',
 *   overlay: RouteOverlay|null}
 * - routeoverlaymanager:enemyindexchanged {enemyIds: Number[]} the enemies whose ring changed
 */
export class RouteOverlayManager extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        ROUTEOVERLAYMANAGER_CHANGED: 'routeoverlaymanager:changed',
        ROUTEOVERLAYMANAGER_ENEMYINDEXCHANGED: 'routeoverlaymanager:enemyindexchanged',
    });

    /**
     * @param {DungeonMap} map
     * @param {Number} maxRoutes Capped at the number of slots in c.map.routeOverlay.slots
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
        this._shownCount = 0;
        /** @type {Map<Number, String>} enemy id -> the ring it was last drawn with */
        this._enemyRings = new Map();
        /** @type {String|null} */
        this._emphasisPublicKey = null;
        this._differences = false;
    }

    /**
     * @param {Object} dungeonRoute The route's map context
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
     * @param {String} publicKey
     * @returns {Boolean} False when the route was not here
     */
    remove(publicKey) {
        let overlay = this.getOverlay(publicKey);
        if (overlay === null) {
            return false;
        }

        this._slots[overlay.getSlot()] = null;
        overlay.cleanup();
        if (this._emphasisPublicKey === publicKey) {
            this._emphasisPublicKey = null;
        }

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
     * @param {String} publicKey
     * @returns {Boolean}
     */
    has(publicKey) {
        return this.getOverlay(publicKey) !== null;
    }

    /**
     * @param {String} publicKey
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
     * @param {String} publicKey
     * @param {Boolean} visible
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
     * @param {Boolean} enabled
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
     * @returns {String|null} The public key of the route asked to be emphasised
     */
    getEmphasis() {
        return this._emphasisPublicKey;
    }

    /**
     * Emphasises one route and recedes the others, or none. A route that is not on the map is not emphasised, and
     * the others do not recede for it, until it is.
     *
     * @param {String|null} publicKey
     */
    setEmphasis(publicKey) {
        if (this._emphasisPublicKey === publicKey) {
            return;
        }

        this._emphasisPublicKey = publicKey;
        this._changed('emphasis', publicKey === null ? null : this.getOverlay(publicKey));
    }

    /**
     * @returns {Boolean} Whether the differences are asked for, whether or not enough routes are on the map to show them
     */
    isDifferences() {
        return this._differences;
    }

    /**
     * @param {Boolean} differences
     */
    setDifferences(differences) {
        if (this._differences === differences) {
            return;
        }

        this._differences = differences;
        this._changed('differences', null);
    }

    /**
     * @returns {Boolean} Whether two or more routes are on the map, which the differences need
     */
    canShowDifferences() {
        return this._shownCount >= 2;
    }

    /**
     * @returns {Boolean}
     */
    isShowingDifferences() {
        return this._differences && this.canShowDifferences();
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
        let emphasisSlot = this._getEmphasisSlot();
        let onlyHereCounts = this._getOnlyHereCounts();

        return this.getOverlays().map(overlay => ({
            slot: overlay.getSlot(),
            publicKey: overlay.getPublicKey(),
            color: overlay.getStyle().color,
            dashArray: overlay.getStyle().dashArray,
            title: overlay.getTitle(),
            authorName: overlay.getAuthorName(),
            url: overlay.getUrl(),
            pullCount: overlay.getPullCount(),
            enemyForces: overlay.getEnemyForces(),
            visible: overlay.isVisible(),
            emphasised: overlay.getSlot() === emphasisSlot,
            onlyHereCount: onlyHereCounts === null || !overlay.isShown() ? null : (onlyHereCounts.get(overlay.getSlot()) ?? 0),
        }));
    }

    /**
     * @param {Number} enemyId
     * @returns {Number[]} The slots of the routes on the map that pull the enemy, ascending
     */
    getEnemySlots(enemyId) {
        return this._enemyIndex.get(enemyId) ?? [];
    }

    /**
     * @param {Number} enemyId
     * @returns {RouteOverlayRingArc[]} One per route on the map that pulls the enemy, in slot order, in the route's
     * colour; dimmed for every route but the emphasised one. While the differences are shown, an enemy every route on
     * the map pulls gets one neutral arc instead.
     */
    getEnemyRingArcs(enemyId) {
        let slots = this.getEnemySlots(enemyId);

        if (slots.length > 0 && slots.length === this._shownCount && this.isShowingDifferences()) {
            return [{color: c.map.routeOverlay.neutralRingColor, opacity: 1}];
        }

        let emphasisSlot = this._getEmphasisSlot();

        return slots.map(slot => ({
            color: this._getStyle(slot).color,
            opacity: emphasisSlot === null || emphasisSlot === slot ? 1 : c.map.routeOverlay.dimmedRingOpacity,
        }));
    }

    /**
     * @param {Number} slot
     * @returns {RouteOverlayStyle}
     * @private
     */
    _getStyle(slot) {
        let style = c.map.routeOverlay.slots[slot];

        return {slot: slot, color: style.color, dashArray: style.dashArray, chipAngle: style.chipAngle};
    }

    /**
     * @param {String} change
     * @param {RouteOverlay|null} overlay
     * @private
     */
    _changed(change, overlay) {
        this._updateEnemyIndex();
        this._applyEmphasis();
        this._refreshEnemyRings();
        this.signal(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, {change: change, overlay: overlay});
    }

    /**
     * @returns {Number|null} The slot of the emphasised route, while it is on the map
     * @private
     */
    _getEmphasisSlot() {
        let overlay = this._emphasisPublicKey === null ? null : this.getOverlay(this._emphasisPublicKey);

        return overlay !== null && overlay.isShown() ? overlay.getSlot() : null;
    }

    /**
     * @returns {Map<Number, Number>|null} slot -> how many enemies only the route in it pulls; null while the
     * differences are not shown
     * @private
     */
    _getOnlyHereCounts() {
        if (!this.isShowingDifferences()) {
            return null;
        }

        let counts = new Map();
        for (let slots of this._enemyIndex.values()) {
            if (slots.length === 1) {
                counts.set(slots[0], (counts.get(slots[0]) ?? 0) + 1);
            }
        }

        return counts;
    }

    /**
     * @private
     */
    _applyEmphasis() {
        let emphasisSlot = this._getEmphasisSlot();
        let overlays = this.getOverlays();

        for (let i = 0; i < overlays.length; i++) {
            let emphasis = null;
            if (emphasisSlot !== null) {
                emphasis = overlays[i].getSlot() === emphasisSlot ? 'emphasised' : 'dimmed';
            }

            if (overlays[i].getEmphasis() !== emphasis) {
                overlays[i].setEmphasis(emphasis);
            }
        }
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

        this._enemyIndex = enemyIndex;
        this._shownCount = overlays.length;
    }

    /**
     * Rebuilds the enemies whose ring differs from the one they were last drawn with.
     *
     * @private
     */
    _refreshEnemyRings() {
        let enemyRings = new Map();
        for (let enemyId of this._enemyIndex.keys()) {
            enemyRings.set(enemyId, JSON.stringify(this.getEnemyRingArcs(enemyId)));
        }

        let changedEnemyIds = [];
        for (let [enemyId, ring] of enemyRings) {
            if (this._enemyRings.get(enemyId) !== ring) {
                changedEnemyIds.push(enemyId);
            }
        }
        for (let enemyId of this._enemyRings.keys()) {
            if (!enemyRings.has(enemyId)) {
                changedEnemyIds.push(enemyId);
            }
        }

        this._enemyRings = enemyRings;

        if (changedEnemyIds.length > 0) {
            this._refreshEnemyVisuals(changedEnemyIds);
            this.signal(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_ENEMYINDEXCHANGED, {enemyIds: changedEnemyIds});
        }
    }

    /**
     * @param {Number[]} enemyIds
     * @private
     */
    _refreshEnemyVisuals(enemyIds) {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

        for (let i = 0; i < enemyIds.length; i++) {
            let enemy = /** @type {Enemy|null} */ (enemyMapObjectGroup.findMapObjectById(enemyIds[i]));
            if (enemy !== null && enemy.visual !== null) {
                enemy.visual.refreshRouteOverlayRing();
            }
        }
    }
}
