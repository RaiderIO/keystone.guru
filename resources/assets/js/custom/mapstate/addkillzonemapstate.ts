import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.ts';
import {KillZone} from '../models/killzone.ts';
import {MapObjectMapState} from './mapobjectmapstate.ts';
import type {SignalEvent} from '../signalable.ts';
import type {Floor} from '../../types/mapping.d.ts';

export class AddKillZoneMapState extends MapObjectMapState<KillZone> {
    constructor(map: DungeonMap, killZone: KillZone) {
        super(map, killZone);
        console.assert(killZone instanceof KillZone, 'killZone is not a KillZone', killZone);
    }

    getName() {
        return 'AddKillZoneMapState';
    }

    start() {
        console.assert(this instanceof AddKillZoneMapState, 'this is not a AddKillZoneMapState', this);
        super.start();

        this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!
            .register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, this._onMapObjectDeleted.bind(this));

        // Start drawing a killzone
        $('.leaflet-draw-draw-killzone')[0].click();
    }

    stop() {
        console.assert(this instanceof AddKillZoneMapState, 'this is not a AddKillZoneMapState', this);
        this.sourceMapObject.floor_id = (getState().getCurrentFloor() as Floor).id;

        this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!.unregister(MapObjectGroup.SIGNALS.OBJECT_DELETED, this);

        super.stop();
    }

    /**
     * Called when a pull was deleted, by this user or another one, while placing a kill area.
     */
    _onMapObjectDeleted(mapObjectDeletedEvent: SignalEvent) {
        console.assert(this instanceof AddKillZoneMapState, 'this is not a AddKillZoneMapState', this);

        if (mapObjectDeletedEvent.data.object === this.sourceMapObject) {
            this.map.setMapState(null);
        }
    }
}
