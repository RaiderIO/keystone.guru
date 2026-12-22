import {MapObjectGroup} from './mapobjectgroup.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class PolylineMapObjectGroup<T extends MapObject = MapObject> extends MapObjectGroup<T> {
    constructor(manager: MapObjectGroupManager, names: string | string[], editable: boolean) {
        super(manager, names, editable);
    }

    _getPolylineOptions(): L.PolylineOptions {
        return {};
    }

    /**
     * Whether the polylines in this group are closed shapes, drawn as a polygon, rather than open lines.
     * @protected
     */
    _isClosedShape(): boolean {
        return false;
    }

    /**
     * Converts polyline.vertices_json to a list of L.LatLngs
     * @protected
     */
    _restorePoints(remoteMapObject: RemoteMapObject): L.LatLngTuple[] {
        return this._verticesJsonToPoints(remoteMapObject.polyline?.vertices_json);
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Polyline<any> | null {
        let points = this._restorePoints(remoteMapObject);

        if (this._isClosedShape()) {
            return points.length > 0 ? L.polygon(points, this._getPolylineOptions()) : null;
        }

        return L.polyline(points, this._getPolylineOptions());
    }

    /**
     * @inheritDoc
     */
    _updateMapObject(remoteMapObject: RemoteMapObject, mapObject: T, options: Record<string, any> = {}): T {
        console.assert(mapObject instanceof MapObject, 'mapObject is not of type MapObject', mapObject);
        (mapObject.layer as L.Polyline).setLatLngs(this._restorePoints(remoteMapObject));

        return mapObject;
    }
}
