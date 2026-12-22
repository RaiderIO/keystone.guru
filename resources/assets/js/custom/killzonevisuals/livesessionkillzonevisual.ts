import {c} from '../constants.ts';
import {KillZoneVisual} from './killzonevisual.ts';
import type {KillZoneVisualOwner, KillZoneVisualOptions} from './killzonevisual.ts';

/**
 * Draws a pull in a live session: everything a {@see KillZoneVisual} draws, plus a line from the pull to each enemy
 * that was overpulled in or after it.
 */
export class LiveSessionKillZoneVisual extends KillZoneVisual {
    declare overpulledEnemiesLayer: L.LayerGroup | null;

    constructor(map: DungeonMap, owner: KillZoneVisualOwner, options: KillZoneVisualOptions = {}) {
        super(map, owner, options);

        /** Draws the connections to the overpulled enemies */
        this.overpulledEnemiesLayer = null;
    }

    /**
     * @param fromLatLng Where the lines start, the centre of the pull
     * @param latLngs Where the overpulled enemies are
     * @param color The pull's colour
     */
    drawOverpulledConnections(fromLatLng: {lat: number, lng: number}, latLngs: L.LatLngExpression[], color: string) {
        let opts = $.extend({}, c.map.killzone.polygonOptions, {color: color, fillColor: color});

        this.overpulledEnemiesLayer = new L.LayerGroup();

        for (let index in latLngs) {
            if (latLngs.hasOwnProperty(index)) {
                this.overpulledEnemiesLayer.addLayer(
                    L.polyline([
                        [fromLatLng.lat, fromLatLng.lng],
                        latLngs[index]
                    ], opts)
                );
            }
        }

        // do not prevent clicking on anything else
        this.enemyConnectionsLayerGroup!.setZIndex(-1000);

        this.enemyConnectionsLayerGroup!.addLayer(this.overpulledEnemiesLayer);
    }

    /**
     * Removes the lines to the overpulled enemies, if any.
     */
    removeOverpulledConnections() {
        if (this.enemyConnectionsLayerGroup !== null && this.overpulledEnemiesLayer !== null) {
            this.enemyConnectionsLayerGroup.removeLayer(this.overpulledEnemiesLayer);
            this.overpulledEnemiesLayer = null;
        }
    }
}
