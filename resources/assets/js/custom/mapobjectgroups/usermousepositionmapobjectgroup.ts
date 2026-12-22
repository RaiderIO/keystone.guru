import {MAP_OBJECT_GROUP_USER_MOUSE_POSITION} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class UserMousePositionMapObjectGroup extends MapObjectGroup<UserMousePosition> {
    static SIGNALS = Object.freeze({
        ...MapObjectGroup.SIGNALS,
        USERMOUSEPOSITION_NEW: 'usermouseposition:new',
    });

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, [MAP_OBJECT_GROUP_USER_MOUSE_POSITION], editable);

        this.fa_class = 'fa-mouse-pointer';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): RemoteMapObject[] {
        // The objects will be populated by the Echo server
        return [];
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Marker {
        let layer = new LeafletIconUserMousePositionMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): UserMousePosition {
        console.assert(this instanceof UserMousePositionMapObjectGroup, 'this is not a UserMousePositionMapObjectGroup', this);

        return new UserMousePosition(this.manager.map, layer);
    }

    isUserToggleable(): boolean {
        return false;
    }

    /**
     * Creates a new user mouse location map object.
     */
    createNewUserMousePosition(echoUser: EchoUser): UserMousePosition {
        console.assert(this instanceof UserMousePositionMapObjectGroup, 'this is not a UserMousePositionMapObjectGroup', this);

        let userMousePosition = this.loadMapObject({
            id: echoUser.getPublicKey(),
            public_key: echoUser.getPublicKey(),
            initials: echoUser.getInitials(),
            color: echoUser.getColor(),
            avatar_url: echoUser.getAvatarUrl(), // May be null if not set
            lat: -125,
            lng: 200,
            index: _.size(this.objects) + 1,
            local: true
        });

        this.signal(UserMousePositionMapObjectGroup.SIGNALS.USERMOUSEPOSITION_NEW, {newUserMousePosition: userMousePosition});
        return userMousePosition;
    }
}
