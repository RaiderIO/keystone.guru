import {getLatLngDistance} from '../util.ts';
import {MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {DungeonFloorSwitchMarkerPayload} from '../../types/map-payload.d.ts';

export class DungeonFloorSwitchMarkerMapObjectGroup extends MapObjectGroup<DungeonFloorSwitchMarker> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER, editable);

        this.fa_class = 'fa-door-open';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): DungeonFloorSwitchMarkerPayload[] {
        return getState().getMapContext().getDungeonFloorSwitchMarkers();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: DungeonFloorSwitchMarkerPayload): L.Marker {
        console.assert(this instanceof DungeonFloorSwitchMarkerMapObjectGroup, 'this is not an DungeonFloorSwitchMarkerMapObjectGroup', this);
        let layer = new LeafletIconMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): DungeonFloorSwitchMarker {
        console.assert(this instanceof DungeonFloorSwitchMarkerMapObjectGroup, 'this is not an DungeonFloorSwitchMarkerMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminDungeonFloorSwitchMarker(this.manager.map, layer);
        } else {
            return new DungeonFloorSwitchMarker(this.manager.map, layer);
        }
    }

    /**
     * @private
     */
    _findMarkerByTargetFloorId(sourceFloorId: number, targetFloorId: number, latLng: L.LatLngLiteral | null, facade: boolean = false): DungeonFloorSwitchMarker | null {
        if (latLng === null) {
            // Center of the map
            latLng = L.latLng(-128, 192);
        }

        let result = null;

        let shortlist = [];

        for (let key in this.objects) {
            let object = this.objects[key];

            if (((facade && object.source_floor_id === sourceFloorId) || (!facade && object.floor_id === sourceFloorId)) &&
                object.target_floor_id === targetFloorId) {
                shortlist.push(object);
            }
        }

        // If there's only one on the shortlist we don't need to do difficult and just return it
        if (shortlist.length === 1) {
            result = shortlist[0];
        } else {
            // Determine the closest one and return it
            let closestDistance = 999999999999999;

            for (let i = 0; i < shortlist.length; i++) {
                let distance = getLatLngDistance((shortlist[i].layer as L.Marker).getLatLng(), latLng);
                if (closestDistance > distance) {
                    result = shortlist[i];
                    closestDistance = distance;
                }
            }
        }

        return result;
    }

    /**
     * Get the closest floor switch marker to a specific floor, on a lat lng on the current floor
     */
    getClosestMarker(floorId: number, targetFloorId: number, latLng: L.LatLngLiteral | null = null, facade: boolean = false): DungeonFloorSwitchMarker | null {
        let result = this._findMarkerByTargetFloorId(floorId, targetFloorId, latLng, facade);

        // If not found, try to find it across all objects we have
        if (result === null) {
            for (let key in this.objects) {
                let object = this.objects[key];
                let onSameFloor = object.floor_id === floorId;

                // Only consider those objects that originate from our floor
                if (onSameFloor) {
                    // Find the marker from the target of that marker, to what we're looking for
                    let foundMarkerOnTargetFloor = this._findMarkerByTargetFloorId(object.target_floor_id!, targetFloorId, {
                        lat: object.lat,
                        lng: object.lng
                    });

                    if (foundMarkerOnTargetFloor !== null) {
                        result = object;

                        break;
                    }
                }

            }
        }

        return result;
    }
}
