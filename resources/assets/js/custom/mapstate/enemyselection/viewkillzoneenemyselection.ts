import {MapObjectGroup} from '../../mapobjectgroups/mapobjectgroup.ts';
import {Enemy} from '../../models/enemy.ts';
import {KillZone, LeafletKillZoneIconEditMode} from '../../models/killzone.ts';
import {EnemySelection} from './enemyselection.ts';
import type {SignalEvent} from '../../signalable.ts';

export class ViewKillZoneEnemySelection extends EnemySelection<KillZone> {
    constructor(map: DungeonMap, sourceMapObject: KillZone) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'ViewKillZoneEnemySelection';
    }

    start() {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        super.start();

        this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!
            .register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, this._onMapObjectDeleted.bind(this));
    }

    stop() {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!.unregister(MapObjectGroup.SIGNALS.OBJECT_DELETED, this);

        super.stop();
    }

    /**
     * Called when a pull was deleted by another user while a pull is selected.
     */
    _onMapObjectDeleted(mapObjectDeletedEvent: SignalEvent) {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);

        if (mapObjectDeletedEvent.data.object === this.sourceMapObject) {
            this.map.setMapState(null);
        }
    }

    /**
     * Filters an enemy if it should be selected or not.
     * @param source MapObject
     * @param enemyCandidate Enemy
     * @protected
     */
    _filter(source: KillZone, enemyCandidate: Enemy): boolean {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        console.assert(source instanceof KillZone, 'source is not a KillZone', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);
        return false;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        return LeafletKillZoneIconEditMode;
    }
}
