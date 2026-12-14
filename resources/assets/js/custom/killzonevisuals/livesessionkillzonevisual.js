/**
 * Draws a pull in a live session: everything a {@see KillZoneVisual} draws, plus a line from the pull to each enemy
 * that was overpulled in or after it.
 */
class LiveSessionKillZoneVisual extends KillZoneVisual {
    /**
     * @param {DungeonMap} map
     * @param {KillZoneVisualOwner} owner
     * @param {KillZoneVisualOptions} options
     */
    constructor(map, owner, options = {}) {
        super(map, owner, options);

        /** @type {L.LayerGroup|null} Draws the connections to the overpulled enemies */
        this.overpulledEnemiesLayer = null;
    }

    /**
     * @param {{lat: Number, lng: Number}} fromLatLng Where the lines start, the centre of the pull
     * @param {Array} latLngs Where the overpulled enemies are
     * @param {String} color The pull's colour
     */
    drawOverpulledConnections(fromLatLng, latLngs, color) {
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
        this.enemyConnectionsLayerGroup.setZIndex(-1000);

        this.enemyConnectionsLayerGroup.addLayer(this.overpulledEnemiesLayer);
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

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        LiveSessionKillZoneVisual,
    });
}
