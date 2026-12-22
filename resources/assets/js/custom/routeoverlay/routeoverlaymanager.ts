import {c} from '../constants.ts';
import {Signalable} from '../signalable.ts';
import {RouteOverlay} from './routeoverlay.ts';
import type {DungeonRouteProperties} from '../mapcontext/mapcontextdungeonroute.ts';
import type {RouteOverlayStyle} from './routeoverlay.ts';
import type {RouteOverlayRingArc} from './routeoverlayring.ts';

export interface RouteOverlaySlot {
    slot: number;
    color: string;
    dashArray: string | null;
    /** The route in the slot, if any */
    overlay: RouteOverlay | null;
}

export interface RouteOverlayLegendEntry {
    slot: number;
    publicKey: string;
    color: string;
    dashArray: string | null;
    title: string;
    authorName: string | null;
    /** The route's own page */
    url: string | null;
    pullCount: number;
    enemyForces: number;
    visible: boolean;
    emphasised: boolean;
    /**
     * How many enemies no other visible route pulls; null while the differences are
     * not shown or the route is not
     */
    onlyHereCount: number | null;
}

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

    declare map: DungeonMap;
    declare maxRoutes: number;
    declare _slots: (RouteOverlay | null)[];
    declare _enabled: boolean;
    declare _enemyIndex: Map<number, number[]>;
    declare _shownCount: number;
    declare _enemyRings: Map<number, string>;
    declare _emphasisPublicKey: string | null;
    declare _differences: boolean;

    /**
     * @param maxRoutes Capped at the number of slots in c.map.routeOverlay.slots
     */
    constructor(map: DungeonMap, maxRoutes: number) {
        super();

        this.map = map;
        this.maxRoutes = Math.min(maxRoutes, c.map.routeOverlay.slots.length);

        this._slots = new Array(this.maxRoutes).fill(null);
        this._enabled = true;
        /** enemy id -> the slots of the shown routes that pull it, ascending */
        this._enemyIndex = new Map();
        this._shownCount = 0;
        /** enemy id -> the ring it was last drawn with */
        this._enemyRings = new Map();
        this._emphasisPublicKey = null;
        this._differences = false;
    }

    /**
     * @param dungeonRoute The route's map context
     * @returns Null when every slot is taken or the route is already here
     */
    add(dungeonRoute: DungeonRouteProperties): RouteOverlay | null {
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
     * @returns False when the route was not here
     */
    remove(publicKey: string): boolean {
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

    has(publicKey: string): boolean {
        return this.getOverlay(publicKey) !== null;
    }

    getOverlay(publicKey: string): RouteOverlay | null {
        return this._slots.find(overlay => overlay !== null && overlay.getPublicKey() === publicKey) ?? null;
    }

    /**
     * @returns In slot order
     */
    getOverlays(): RouteOverlay[] {
        return this._slots.filter(overlay => overlay !== null);
    }

    /**
     * @returns The routes that are switched on, in slot order
     */
    getVisibleOverlays(): RouteOverlay[] {
        return this.getOverlays().filter(overlay => overlay.isVisible());
    }

    isFull(): boolean {
        return !this._slots.includes(null);
    }

    /**
     * Switches one route on or off.
     *
     * @returns False when the route is not here
     */
    setVisible(publicKey: string, visible: boolean): boolean {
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

    isEnabled(): boolean {
        return this._enabled;
    }

    /**
     * Draws the overlays, or takes them all off the map, without touching which routes are here or switched on.
     */
    setEnabled(enabled: boolean) {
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
     * @returns The public key of the route asked to be emphasised
     */
    getEmphasis(): string | null {
        return this._emphasisPublicKey;
    }

    /**
     * Emphasises one route and recedes the others, or none. A route that is not on the map is not emphasised, and
     * the others do not recede for it, until it is.
     */
    setEmphasis(publicKey: string | null) {
        if (this._emphasisPublicKey === publicKey) {
            return;
        }

        this._emphasisPublicKey = publicKey;
        this._changed('emphasis', publicKey === null ? null : this.getOverlay(publicKey));
    }

    /**
     * @returns Whether the differences are asked for, whether or not enough routes are on the map to show them
     */
    isDifferences(): boolean {
        return this._differences;
    }

    setDifferences(differences: boolean) {
        if (this._differences === differences) {
            return;
        }

        this._differences = differences;
        this._changed('differences', null);
    }

    /**
     * @returns Whether two or more routes are on the map, which the differences need
     */
    canShowDifferences(): boolean {
        return this._shownCount >= 2;
    }

    isShowingDifferences(): boolean {
        return this._differences && this.canShowDifferences();
    }

    /**
     * @returns Every slot, taken or not
     */
    getSlots(): RouteOverlaySlot[] {
        return this._slots.map((overlay, slot) => {
            let style = this._getStyle(slot);

            return {slot: slot, color: style.color, dashArray: style.dashArray, overlay: overlay};
        });
    }

    /**
     * @returns One per route, in slot order
     */
    getLegendEntries(): RouteOverlayLegendEntry[] {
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
     * @returns The slots of the routes on the map that pull the enemy, ascending
     */
    getEnemySlots(enemyId: number): number[] {
        return this._enemyIndex.get(enemyId) ?? [];
    }

    /**
     * @returns One per route on the map that pulls the enemy, in slot order, in the route's
     * colour; dimmed for every route but the emphasised one. While the differences are shown, an enemy every route on
     * the map pulls gets one neutral arc instead.
     */
    getEnemyRingArcs(enemyId: number): RouteOverlayRingArc[] {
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
     * @private
     */
    _getStyle(slot: number): RouteOverlayStyle {
        let style = c.map.routeOverlay.slots[slot];

        return {slot: slot, color: style.color, dashArray: style.dashArray, chipAngle: style.chipAngle};
    }

    /**
     * @private
     */
    _changed(change: string, overlay: RouteOverlay | null) {
        this._updateEnemyIndex();
        this._applyEmphasis();
        this._refreshEnemyRings();
        this.signal(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, {change: change, overlay: overlay});
    }

    /**
     * @returns The slot of the emphasised route, while it is on the map
     * @private
     */
    _getEmphasisSlot(): number | null {
        let overlay = this._emphasisPublicKey === null ? null : this.getOverlay(this._emphasisPublicKey);

        return overlay !== null && overlay.isShown() ? overlay.getSlot() : null;
    }

    /**
     * @returns slot -> how many enemies only the route in it pulls; null while the
     * differences are not shown
     * @private
     */
    _getOnlyHereCounts(): Map<number, number> | null {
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
     * @private
     */
    _refreshEnemyVisuals(enemyIds: number[]) {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        for (let i = 0; i < enemyIds.length; i++) {
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyIds[i]);
            if (enemy !== null && enemy.visual !== null) {
                enemy.visual.refreshRouteOverlayRing();
            }
        }
    }
}
