import {DungeonMap} from '../dungeonmap.js';
import {Signalable} from '../signalable.ts';

/** What a map control registers on L.Control with L.Control.extend() */
export interface MapControlOptions {
    onAdd: (leafletMap: L.Map) => HTMLElement;
}

export class MapControl {
    declare map: DungeonMap;
    declare _mapControl: L.Control | null;

    constructor(map: DungeonMap) {
        console.assert(this instanceof MapControl, 'this is not MapControls', this);
        console.assert(map instanceof DungeonMap, 'map is not DungeonMap', map);

        this.map = map;
        this._mapControl = null;
    }

    /**
     * Cleans up the MapControl; removing it from the current LeafletMap.
     */
    cleanup() {
        console.assert(this instanceof MapControl, 'this is not MapControl', this);

        if (this._mapControl !== null && typeof this._mapControl !== 'undefined') {
            this.map.leafletMap.removeControl(this._mapControl);
        }

        Signalable.unregisterAll(this);
    }

    addControl() {

    }
}
