import {c} from '../constants.ts';
import {KillZoneGeometry} from '../killzonevisuals/killzonegeometry.ts';
import type {KillZoneVisualOwner} from '../killzonevisuals/killzonevisual.ts';
import type {RemoteMapObject} from '../mapobjectgroups/mapobjectgroup.ts';
import type {Floor} from '../../types/mapping.d.ts';

/**
 * One pull of a route overlay, as the {@see KillZoneVisual} that draws it sees it: an outline in the route's colour
 * and dash pattern, no fill, pushed further out the higher the route's slot so that routes pulling the same pack
 * draw nested outlines, and a chip with the pull number.
 */
export class RouteOverlayPull implements KillZoneVisualOwner {
    declare overlay: RouteOverlay;
    declare killZone: RemoteMapObject;
    declare id: string;

    /**
     * @param killZone One of the killZones of the route's map context
     */
    constructor(overlay: RouteOverlay, killZone: RemoteMapObject) {
        this.overlay = overlay;
        this.killZone = killZone;
        /** Never a number, so that it cannot be mistaken for the id of one of the map's own pulls */
        this.id = `routeoverlay-${overlay.getSlot()}-${killZone.id}`;
    }

    getVisualLayerGroup(): L.LayerGroup {
        return this.overlay.layerGroup;
    }

    getVisualPoints(): {latLngs: [number, number][], labelDirection: L.Direction} {
        return KillZoneGeometry.getPoints(
            this.overlay.map,
            this.killZone.enemies ?? [],
            (getState().getCurrentFloor() as Floor).id,
            this._getKillArea()
        );
    }

    getVisualMargin(): number {
        return c.map.routeOverlay.margin + (this.overlay.getSlot() * c.map.routeOverlay.marginStep);
    }

    getVisualPolygonOptions(): L.PolylineOptions {
        let style = this.overlay.getStyle();

        return {
            color: style.color,
            weight: c.map.routeOverlay.outlineWeight,
            opacity: 1,
            fill: false,
            dashArray: style.dashArray as string | undefined,
            interactive: false,
            pane: this.overlay.getPane(),
        };
    }

    getVisualLabel(): {text: string, color: string, spells: Spell[]} {
        return {text: `${this.killZone.index}`, color: this.overlay.getStyle().color, spells: []};
    }

    /**
     * @returns Leaflet tooltip options that put the chip at the route's angle from the middle of the pull
     */
    getLabelTooltipOptions(): L.TooltipOptions {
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
     * @private
     */
    _getKillArea(): {floorId: number, lat: number, lng: number} | null {
        let killZone = this.killZone;
        if (killZone.floor_id === null || killZone.floor_id === undefined ||
            killZone.lat === null || killZone.lat === undefined ||
            killZone.lng === null || killZone.lng === undefined) {
            return null;
        }

        return {floorId: killZone.floor_id, lat: killZone.lat, lng: killZone.lng};
    }
}
