import {MAP_OBJECT_GROUP_PLAYER_POSITION} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class PlayerPositionMapObjectGroup extends MapObjectGroup<PlayerPosition> {
    declare _playerPositionsByGuid: Record<string, PlayerPosition>;
    declare _lastAppliedByGuid: Record<string, string>;

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, [MAP_OBJECT_GROUP_PLAYER_POSITION], editable);

        this._playerPositionsByGuid = {};
        /** The last position and class/spec applied per player */
        this._lastAppliedByGuid = {};
    }

    /**
     * Players are added from the live session state once the map has loaded, see {@see LiveSessionStateManager}.
     * @inheritDoc
     */
    _getRawObjects(): RemoteMapObject[] {
        return [];
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Marker {
        let layer = new LeafletIconPlayerPositionMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));

        return layer;
        // return new LeafletIconPlayerPositionMarker(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): PlayerPosition {
        console.assert(this instanceof PlayerPositionMapObjectGroup, 'this is not a PlayerPositionMapObjectGroup', this);

        return new PlayerPosition(this.manager.map, layer);
    }

    /**
     * @private
     */
    _getPlayerPositionByGuid(playerGuid: string): PlayerPosition | null {
        // Try to fill the cache if it's not found
        if (!this._playerPositionsByGuid[playerGuid]) {
            for (let key in this.objects) {
                let playerPosition = this.objects[key];
                if (playerPosition.player_guid === playerGuid) {
                    this._playerPositionsByGuid[playerGuid] = playerPosition;
                    break;
                }
            }
        }

        return this._playerPositionsByGuid[playerGuid] ?? null;
    }

    isUserToggleable(): boolean {
        return false;
    }

    createOrUpdatePlayerPosition(playerGuid: string, characterName: string, lat: number, lng: number, floorId: number, classId: number | null = null, specializationId: number | null = null, specializationIconUrl: string | null = null) {
        console.assert(this instanceof PlayerPositionMapObjectGroup, 'this is not a PlayerPositionMapObjectGroup', this);

        let obj = this._getPlayerPositionByGuid(playerGuid);
        let applied = JSON.stringify([lat, lng, floorId, classId, specializationId, specializationIconUrl]);
        if (obj !== null) {
            // Every state carries every player; one that has not moved must not restart its glide
            if (this._lastAppliedByGuid[playerGuid] === applied) {
                return;
            }

            obj.setClassSpecialization(classId, specializationId, specializationIconUrl);
            obj.moveTo(lat, lng, floorId);
        } else {
            obj = this.loadMapObject({
                id: playerGuid,
                character_name: characterName,
                lat: lat,
                lng: lng,
                floor_id: floorId,
                class_id: classId,
                specialization_id: specializationId,
                specialization_icon_url: specializationIconUrl,
            });
            this._playerPositionsByGuid[playerGuid] = obj;
        }
        this._lastAppliedByGuid[playerGuid] = applied;

        this.setMapObjectVisibility(obj, obj.shouldBeVisible());
    }
}
