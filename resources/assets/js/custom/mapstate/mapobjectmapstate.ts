import {MapObject} from '../models/mapobject.ts';
import {MapState} from './mapstate.ts';

export class MapObjectMapState<T extends MapObject | null = MapObject> extends MapState {
    declare sourceMapObject: T;

    constructor(map: DungeonMap, sourceMapObject: T) {
        super(map);

        console.assert(
            sourceMapObject instanceof MapObject || sourceMapObject === null,
            'sourceMapObject is not a MapObject',
            sourceMapObject
        );
        this.sourceMapObject = sourceMapObject;
    }

    getName() {
        return 'MapObjectMapState';
    }

    /**
     * Get the map object that initiated this selection.
     */
    getMapObject(): T {
        return this.sourceMapObject;
    }
}
