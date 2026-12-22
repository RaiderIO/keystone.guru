import {c} from '../constants.ts';
import {KillZoneGeometry} from '../killzonevisuals/killzonegeometry.ts';

/** @typedef {import('../killzonevisuals/killzonevisual.ts').KillZoneVisualOwner} KillZoneVisualOwner */

/** @typedef {import('../../types/mapping.d.ts').Floor} Floor */

/**
 * One pull of a route overlay, as the {@see KillZoneVisual} that draws it sees it: an outline in the route's colour
 * and dash pattern, no fill, pushed further out the higher the route's slot so that routes pulling the same pack
 * draw nested outlines, and a chip with the pull number.
 *
 * @implements {KillZoneVisualOwner}
 */
export class RouteOverlayPull {
    /**
     * @param {RouteOverlay} overlay
     * @param {Object} killZone One of the killZones of the route's map context
     */
    constructor(overlay, killZone) {
        /** @type {RouteOverlay} */
        this.overlay = overlay;
        this.killZone = killZone;
        /** @type {String} Never a number, so that it cannot be mistaken for the id of one of the map's own pulls */
        this.id = `routeoverlay-${overlay.getSlot()}-${killZone.id}`;
    }

    /**
     * @returns {L.LayerGroup}
     */
    getVisualLayerGroup() {
        return this.overlay.layerGroup;
    }

    /**
     * @returns {{latLngs: [Number, Number][], labelDirection: L.Direction}}
     */
    getVisualPoints() {
        return KillZoneGeometry.getPoints(
            this.overlay.map,
            this.killZone.enemies ?? [],
            /** @type {Floor} */ (getState().getCurrentFloor()).id,
            this._getKillArea()
        );
    }

    /**
     * @returns {Number}
     */
    getVisualMargin() {
        return c.map.routeOverlay.margin + (this.overlay.getSlot() * c.map.routeOverlay.marginStep);
    }

    /**
     * @returns {Object}
     */
    getVisualPolygonOptions() {
        let style = this.overlay.getStyle();

        return {
            color: style.color,
            weight: c.map.routeOverlay.outlineWeight,
            opacity: 1,
            fill: false,
            dashArray: style.dashArray,
            interactive: false,
            pane: this.overlay.getPane(),
        };
    }

    /**
     * @returns {{text: String, color: String, spells: Spell[]}}
     */
    getVisualLabel() {
        return {text: `${this.killZone.index}`, color: this.overlay.getStyle().color, spells: []};
    }

    /**
     * @returns {Object} Leaflet tooltip options that put the chip at the route's angle from the middle of the pull
     */
    getLabelTooltipOptions() {
        let angle = this.overlay.getStyle().chipAngle * Math.PI / 180;
        let distance = c.map.routeOverlay.chipDistance;

        return {
            direction: 'center',
            offset: [Math.round(Math.cos(angle) * distance), Math.round(Math.sin(angle) * distance)],
            className: 'leaflet-tooltip-route-overlay-chip',
            pane: this.overlay.getLabelPane(),
        };
    }

    /**
     * @returns {{floorId: Number, lat: Number, lng: Number}|null}
     * @private
     */
    _getKillArea() {
        let killZone = this.killZone;
        if (killZone.floor_id === null || killZone.floor_id === undefined ||
            killZone.lat === null || killZone.lat === undefined ||
            killZone.lng === null || killZone.lng === undefined) {
            return null;
        }

        return {floorId: killZone.floor_id, lat: killZone.lat, lng: killZone.lng};
    }
}
