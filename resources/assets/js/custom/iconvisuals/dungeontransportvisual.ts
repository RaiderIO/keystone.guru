import {IconVisual, type IconVisualOwner} from './iconvisual.ts';

/**
 * What a {@see DungeonTransportVisual} asks of the transport it draws, on top of {@see IconVisualOwner}.
 * travel is called when the transport is clicked, setMouseOver when the cursor enters
 * or leaves the transport
 */
export type DungeonTransportVisualOwner = IconVisualOwner & {
    travel: () => void,
    setMouseOver: (value: boolean) => void,
};

/**
 * Draws a transport: its icon, the line to its partner (with an arrowhead halfway when the link is one-way), the
 * pair's path on floors neither end may be on, and the click and hover on the transport.
 */
export class DungeonTransportVisual extends IconVisual {
    declare pathLayer: L.FeatureGroup | null;

    constructor(map: DungeonMap, owner: DungeonTransportVisualOwner) {
        super(map, owner);

        /** Lives outside the decorator, since a path can cross floors neither end is on */
        this.pathLayer = null;
    }

    /**
     * @param options Leaflet path options of the line
     * @returns The line, with an arrowhead halfway when the link is one-way.
     */
    createConnectionLayers(latLngs: L.LatLngExpression[], options: L.PolylineOptions, oneWay: boolean): L.Layer[] {
        let polyline = L.polyline(latLngs, options);
        let layers: L.Layer[] = [polyline];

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
     * @param runs Lists of points, each drawn as its own line
     * @param options Leaflet path options of the lines
     */
    createConnectionGroup(runs: L.LatLngExpression[][], options: L.PolylineOptions, oneWay: boolean): L.FeatureGroup {
        return L.featureGroup(runs.flatMap(latLngs => this.createConnectionLayers(latLngs, options, oneWay)));
    }

    /**
     * Replaces the pair's path on the map.
     *
     * @param pathLayer Null to only remove the current one
     */
    setPathLayer(pathLayer: L.FeatureGroup | null) {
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
        this.owner.getVisualLayer()!.on('click', () => (this.owner as DungeonTransportVisualOwner).travel())
            .on('mouseover', () => {
                (this.owner as DungeonTransportVisualOwner).setMouseOver(true);
            })
            .on('mouseout', () => {
                (this.owner as DungeonTransportVisualOwner).setMouseOver(false);
            });
    }
}
