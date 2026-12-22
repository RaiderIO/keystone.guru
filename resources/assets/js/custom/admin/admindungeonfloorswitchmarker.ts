import {DungeonFloorSwitchMarker} from '../models/dungeonfloorswitchmarker.ts';
import type {DungeonMap} from '../dungeonmap.js';

export class AdminDungeonFloorSwitchMarker extends DungeonFloorSwitchMarker {

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        this.setSynced(false);

        this.target_floor_id = null;
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof AdminDungeonFloorSwitchMarker, 'this is not an AdminDungeonFloorSwitchMarker', this);
        super.onLayerInit();

        this.layer!.off('click');
    }

    /**
     * Return the text that is displayed on the label of this Map Icon.
     */
    getDisplayText(): string {
        console.assert(this instanceof AdminDungeonFloorSwitchMarker, 'this is not an AdminDungeonFloorSwitchMarker', this);

        let targetFloor = getState().getMapContext().getFloorById(this.target_floor_id!);

        if (targetFloor !== false) {
            return `Target: ${lang.get(targetFloor.name)}`;
        } else {
            return `Unknown target`;
        }
    }


    _getDecorator(): null {
        return null;
    }
}
