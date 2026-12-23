import {MountableArea} from '../models/mountablearea.ts';
import type {DungeonMap} from '../dungeonmap.ts';

export class AdminMountableArea extends MountableArea {
    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer);
    }

    isEditableByPopup(): boolean {
        return true;
    }

    toString(): string {
        console.assert(this instanceof AdminMountableArea, 'this is not an AdminMountableArea', this);

        return 'Mountable area-' + this.id;
    }

    cleanup(): void {
        console.assert(this instanceof AdminMountableArea, 'this is not an AdminMountableArea', this);

        super.cleanup();
    }
}
