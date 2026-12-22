import {MapObjectGroup} from './mapobjectgroup.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class PolygonMapObjectGroup<T extends MapObject = MapObject> extends MapObjectGroup<T> {
    declare options: L.PolylineOptions;

    constructor(manager: MapObjectGroupManager, names: string | string[], editable: boolean) {
        super(manager, names, editable);

        this.options = {};
    }

    /**
     * @protected
     */
    _setColor(color: string) {
        this.options.color = color;
    }

    /**
     * Converts vertices_json to a list of L.LatLngs
     * @protected
     */
    _restorePoints(remoteMapObject: RemoteMapObject): L.LatLngTuple[] {
        return this._verticesJsonToPoints(remoteMapObject.vertices_json);
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Polygon | null {
        let points = this._restorePoints(remoteMapObject);
        return points.length > 0 ? L.polygon(points, this.options) : null;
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
