import {ConcaveHull} from '../concavehull.ts';
import {createOffsetPolygon} from '../util.ts';
import {PolylineVisual} from './polylinevisual.ts';

/**
 * Draws a closed polyline as an offset hull around its points (enemy packs, mountable areas).
 */
export class HullPolylineVisual extends PolylineVisual {
    /**
     * @param points [lat, lng] pairs
     * @param margin How far the outline lies outside the hull
     * @param arcSegments Arc segments of a rounded corner, by the number of hull points
     * @param polygonOptions Leaflet path options of the outline
     * @returns Null when the points do not span a hull
     */
    createHullLayer(points: [number, number][], margin: number, arcSegments: (hullPointCount: number) => number, polygonOptions: L.PolylineOptions): L.Polygon | null {
        let result = null;

        if (points.length > 1) {
            let hullPoints = ConcaveHull.getHull(points);

            // Only if we can actually make an offset
            if (hullPoints.length > 1) {
                try {
                    let offsetLatLngs = createOffsetPolygon(
                        hullPoints.map(point => ({lat: point[0], lng: point[1]})),
                        margin,
                        arcSegments(hullPoints.length)
                    );

                    result = L.polygon([offsetLatLngs], polygonOptions);
                } catch (error) {
                    // Not particularly interesting to spam the console with
                    console.error('Unable to create offset hull polygon', error);
                }
            }
        }

        return result;
    }

    /**
     * Binds a label to the hull that follows the cursor.
     */
    bindLabel(text: string) {
        this.owner.getVisualLayer().bindTooltip(text, {
            sticky: true,
            direction: 'top'
        });
    }
}
