import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.ts';
import {MapIcon} from '../models/mapicon.ts';
import {MapObjectMapState} from './mapobjectmapstate.ts';
import type {Floor} from '../../types/mapping.d.ts';
import type {SignalEvent} from '../signalable.ts';

export class AddAwakenedObeliskGatewayMapState extends MapObjectMapState<MapIcon> {
    constructor(map: DungeonMap, sourceMapObject: MapIcon) {
        super(map, sourceMapObject);
        console.assert(sourceMapObject instanceof MapIcon, 'sourceMapObject is not a MapIcon', sourceMapObject);
        console.assert(sourceMapObject.getMapIconType().isAwakenedObelisk(), 'sourceMapObject is not an Awakened Obelisk!', sourceMapObject);

        let mapIconManager = this.map.mapObjectGroupManager.getMapIconMapObjectGroup()!;
        mapIconManager.register(MapObjectGroup.SIGNALS.SAVE_SUCCESS, this, this._onSaveSuccess.bind(this));
    }

    getName() {
        return 'AddAwakenedObeliskGatewayMapState';
    }


    start() {
        console.assert(this instanceof AddAwakenedObeliskGatewayMapState, 'this is not a AddAwakenedObeliskGatewayMapState', this);
        super.start();

        // Start drawing an obelisk gateway
        $('.leaflet-draw-draw-awakenedobeliskgatewaymapicon')[0].click();
    }

    stop() {
        console.assert(this instanceof AddAwakenedObeliskGatewayMapState, 'this is not a AddAwakenedObeliskGatewayMapState', this);
        super.stop();

        this.sourceMapObject.floor_id = (getState().getCurrentFloor() as Floor).id;

        let mapIconManager = this.map.mapObjectGroupManager.getMapIconMapObjectGroup()!;
        mapIconManager.unregister(MapObjectGroup.SIGNALS.SAVE_SUCCESS, this);
    }

    /**
     *
     * @private
     */
    _onSaveSuccess(saveSuccessEvent: SignalEvent) {
        console.assert(this instanceof AddAwakenedObeliskGatewayMapState, 'this is not a AddAwakenedObeliskGatewayMapState', this);
        let addedGateway = saveSuccessEvent.data.object;

        // Find the gateway that was potentially already there
        let mapIconManager = this.map.mapObjectGroupManager.getMapIconMapObjectGroup()!;
        for (let key in mapIconManager.objects) {
            let mapIconCandidate = mapIconManager.objects[key];

            // Found a match..
            if (mapIconCandidate.linked_awakened_obelisk_id === this.sourceMapObject.id) {
                // Get rid of it, we've made a new one
                mapIconCandidate.delete();

                // Hide it right away, otherwise we get some brief overlap with 2 lines
                mapIconCandidate.localDelete();
            }
        }

        // Find the path that was potentially already there
        let pathManager = this.map.mapObjectGroupManager.getPathMapObjectGroup()!;
        for (let key in pathManager.objects) {
            let pathCandidate = pathManager.objects[key];

            // Found a match..
            if (pathCandidate.linked_awakened_obelisk_id === this.sourceMapObject.id) {
                // Get rid of it, we've made a new one
                pathCandidate.delete();

                // Hide it right away, otherwise we get some brief overlap with 2 lines
                pathCandidate.localDelete();
            }
        }

        // Link the gateway to the obelisk
        addedGateway.setMapIconTypeId(getState().getMapContext().getAwakenedObeliskGatewayMapIconType().id);
        addedGateway.linked_awakened_obelisk_id = this.sourceMapObject.id;
        addedGateway.comment = this.sourceMapObject.getDisplayText();
        addedGateway.save();

        let addedPath = pathManager.createNewPath([{
            lat: this.sourceMapObject.layer!.getLatLng().lat,
            lng: this.sourceMapObject.layer!.getLatLng().lng
        }, {
            lat: addedGateway.layer.getLatLng().lat,
            lng: addedGateway.layer.getLatLng().lng,
        }], {linked_awakened_obelisk_id: this.sourceMapObject.id});

        // Reset map state to null so this map state ends
        this.map.setMapState(null);
    }
}
