import {MAP_OBJECT_GROUP_MOUNTABLE_AREA, c} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {MountableAreaPayload} from '../../types/map-payload.d.ts';

export class MountableAreaMapObjectGroup extends PolylineMapObjectGroup<MountableArea> {
    declare title: string;

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_MOUNTABLE_AREA, editable);

        this.title = 'Hide/show mountable areas';
        this.fa_class = 'fa-horse-head';
    }

    /**
     * @inheritDoc
     */
    _getPolylineOptions(): L.PolylineOptions {
        return {color: c.map.mountablearea.color};
    }

    /**
     * @inheritDoc
     */
    _isClosedShape(): boolean {
        return true;
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): MountableAreaPayload[] {
        return getState().getMapContext().getMountableAreas();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): MountableArea {
        console.assert(this instanceof MountableAreaMapObjectGroup, 'this is not an MountableAreaMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminMountableArea(this.manager.map, layer);
        } else {
            return new MountableArea(this.manager.map, layer);
        }
    }
}
