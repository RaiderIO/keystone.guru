// @ts-nocheck
/**
 * What a {@see DungeonTransportVisual} asks of the transport it draws, on top of {@see IconVisualOwner}.
 *
 * @typedef {Object} DungeonTransportVisualOwner
 * @property {function()} travel Called when the transport is clicked
 * @property {function(Boolean)} setMouseOver Called when the cursor enters or leaves the transport
 */

/**
 * Draws a transport: its icon, the line to its partner (with an arrowhead halfway when the link is one-way), the
 * pair's path on floors neither end may be on, and the click and hover on the transport.
 */
class DungeonTransportVisual extends IconVisual {
    /**
     * @param {DungeonMap} map
     * @param {DungeonTransportVisualOwner} owner
     */
    constructor(map, owner) {
        super(map, owner);

        /** @type {L.FeatureGroup|null} Lives outside the decorator, since a path can cross floors neither end is on */
        this.pathLayer = null;
    }

    /**
     * @param {Array} latLngs
     * @param {Object} options Leaflet path options of the line
     * @param {Boolean} oneWay
     * @returns {L.Layer[]} The line, with an arrowhead halfway when the link is one-way.
     */
    createConnectionLayers(latLngs, options, oneWay) {
        let polyline = L.polyline(latLngs, options);
        let layers = [polyline];

        if (oneWay) {
            layers.push(L.polylineDecorator(polyline, {
                patterns: [{
                    offset: '50%',
                    repeat: 0,
                    symbol: L.Symbol.arrowHead({
                        pixelSize: 12,
                        pathOptions: {fillOpacity: options.opacity, weight: 0, color: options.color},
                    }),
                }],
            }));
        }

        return layers;
    }

    /**
     * @param {Array} runs Lists of points, each drawn as its own line
     * @param {Object} options Leaflet path options of the lines
     * @param {Boolean} oneWay
     * @returns {L.FeatureGroup}
     */
    createConnectionGroup(runs, options, oneWay) {
        return L.featureGroup(runs.flatMap(latLngs => this.createConnectionLayers(latLngs, options, oneWay)));
    }

    /**
     * Replaces the pair's path on the map.
     *
     * @param {L.FeatureGroup|null} pathLayer Null to only remove the current one
     */
    setPathLayer(pathLayer) {
        if (this.pathLayer !== null) {
            this.map.leafletMap.removeLayer(this.pathLayer);
        }

        this.pathLayer = pathLayer;
        if (this.pathLayer !== null) {
            this.pathLayer.addTo(this.map.leafletMap);
        }
    }

    /**
     * Hands clicks on the transport, and the cursor entering and leaving it, to the owner.
     */
    bindInteractions() {
        this.owner.getVisualLayer().on('click', () => this.owner.travel())
            .on('mouseover', () => {
                this.owner.setMouseOver(true);
            })
            .on('mouseout', () => {
                this.owner.setMouseOver(false);
            });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        DungeonTransportVisual,
    });
}
