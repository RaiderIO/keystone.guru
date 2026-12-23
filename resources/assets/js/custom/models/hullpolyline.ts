import {DungeonMap} from '../dungeonmap.ts';
import {HullPolylineVisual} from '../polylinevisuals/hullpolylinevisual.ts';
import {Polyline} from './polyline.ts';

/**
 * A closed polyline that, outside the mapping editor, is drawn as the concave hull of a set of points pushed
 * outwards by a margin. It has no weight picker and no animated layer.
 */
export class HullPolyline extends Polyline {
    declare visual: HullPolylineVisual;

    /**
     * @inheritDoc
     */
    _isWeightEditable(): boolean {
        return false;
    }

    /**
     * @inheritDoc
     */
    _isAnimatable(): boolean {
        return false;
    }

    /**
     * The points to wrap the hull around.
     * @returns List of [lat, lng] points
     */
    _getHullPoints(): [number, number][] {
        return [];
    }

    _getHullMargin(): number {
        return 0;
    }

    /**
     * @returns Receives the number of hull points, returns the number of segments of each rounded corner
     */
    _getHullArcSegments(): (hullPointCount: number) => number {
        return () => 0;
    }

    _getHullPolygonOptions(): L.PolylineOptions {
        return {};
    }

    _getHullMapObjectGroup(): MapObjectGroup | null {
        return null;
    }

    /**
     * Builds a polygon around the concave hull of the given points, pushed outwards by the hull margin.
     *
     * @param points List of [lat, lng] points
     * @returns Null when fewer than two points were given, or no offset could be made
     */
    _createHullLayer(points: [number, number][]): L.Polygon | null {
        return this.visual.createHullLayer(
            points,
            this._getHullMargin(),
            this._getHullArcSegments(),
            this._getHullPolygonOptions()
        );
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): HullPolylineVisual {
        return new HullPolylineVisual(map, this);
    }

    /**
     * Replaces this map object's layer with the hull around its current points.
     */
    _updateHullLayer(): void {
        console.assert(this instanceof HullPolyline, 'this is not a HullPolyline', this);

        this._getHullMapObjectGroup()!.setLayerToMapObject(this._createHullLayer(this._getHullPoints()), this);
        this.rebindTooltip();
    }
}
