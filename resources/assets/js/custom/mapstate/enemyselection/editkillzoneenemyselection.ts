import {MapObjectGroup} from '../../mapobjectgroups/mapobjectgroup.ts';
import {Enemy} from '../../models/enemy.ts';
import {KillZone, LeafletKillZoneIconEditMode} from '../../models/killzone.ts';
import {MapObject} from '../../models/mapobject.ts';
import {EnemySelection} from './enemyselection.ts';
import type {SignalEvent} from '../../signalable.ts';

export class EditKillZoneEnemySelection extends EnemySelection<KillZone> {

    declare _changedKillZoneIds: number[];
    declare _previousKillZoneEnemySelection: MapState | null;
    declare _blackListedKillZoneIds: number[];

    constructor(map: DungeonMap, sourceMapObject: KillZone, previousKillZoneEnemySelection: MapState | null = null) {
        super(map, sourceMapObject);

        // There is no killzone map object group when a page hides it
        // (e.g. Explore mode's view.blade.php), which happens for the throwaway selection that
        // EditKillZoneEnemySelection.isEnemySelectable() constructs purely to reuse the filter logic.
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        if (killZoneMapObjectGroup) {
            killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, this._onMapObjectDeleted.bind(this));
        }

        this._changedKillZoneIds = [];
        this._previousKillZoneEnemySelection = previousKillZoneEnemySelection;

        // Ignore these KillZone's events until they're removed from the blacklist
        this._blackListedKillZoneIds = [];

        // Prevent the previous killzone selection from triggering change events in THIS selection
        // This would cause a cascade of .save() calls since the previous change would cause this selection to
        // save it as 'this killzone changed', which is not what we want. This code prevents those calls from
        // affecting the new selection instance
        if (this._previousKillZoneEnemySelection instanceof EditKillZoneEnemySelection) {
            // Every new pull is -1 until it is saved, so that id may stand for another pull by now
            this._blackListedKillZoneIds = this._previousKillZoneEnemySelection._changedKillZoneIds.filter(id => id > 0);

            // Once their save has ended, we can safely remove them from the blacklist
            for (let index in this._blackListedKillZoneIds) {
                if (this._blackListedKillZoneIds.hasOwnProperty(index)) {
                    let killZoneId = this._blackListedKillZoneIds[index];
                    let killZone = killZoneMapObjectGroup!.findMapObjectById(killZoneId);
                    if (killZone !== null) {
                        killZone.register([MapObject.SIGNALS.SAVE_SUCCESS, MapObject.SIGNALS.SAVE_ERROR], this, this._killZoneSaveEnded.bind(this));
                    }
                }
            }
        }
    }

    getName() {
        return 'EditKillZoneEnemySelection';
    }

    /**
     * @inheritDoc
     */
    shouldWarnUnsavedChanges() {
        // Changes to pulls are only sent to the server in stop() - anything still queued is unsaved
        if (this._changedKillZoneIds.length > 0) {
            return true;
        }

        // A freshly created pull is saved by createNewPull() _before_ this map state is constructed, so
        // its save may still be in flight (or have failed) while nothing is queued here yet
        let killZone = this.getMapObject();
        return killZone !== null && !killZone.synced;
    }

    /**
     *
     * @private
     */
    _killZoneSaveEnded(saveEndedEvent: SignalEvent) {
        let index = $.inArray(saveEndedEvent.context.id, this._blackListedKillZoneIds);
        if (index !== -1) {
            // Remove it
            this._blackListedKillZoneIds.splice(index, 1);
        }

        // Unreg - we're done
        saveEndedEvent.context.unregister([MapObject.SIGNALS.SAVE_SUCCESS, MapObject.SIGNALS.SAVE_ERROR], this);
    }

    /**
     * Filters an enemy if it should be selected or not.
     * @param source MapObject
     * @param enemyCandidate Enemy
     * @protected
     */
    _filter(source: KillZone, enemyCandidate: Enemy): boolean {
        console.assert(this instanceof EditKillZoneEnemySelection, 'this is not a EditKillZoneEnemySelection', this);
        console.assert(source instanceof KillZone, 'source is not a KillZone', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);

        return true;
        // If we're editing a pull that contains the last boss, disallow selecting of ANY pillar bosses
        if (source.isLinkedToLastBoss()) {
            return !enemyCandidate.isAwakenedNpc();
        } else {
            // Otherwise, just don't select pillar bosses that are at the last boss. They are managed by us only.
            return !enemyCandidate.isLinkedToLastBoss();
        }
        //enemyCandidate.getKillZone() === null || enemyCandidate.getKillZone().id === source.id;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        console.assert(this instanceof EditKillZoneEnemySelection, 'this is not a EditKillZoneEnemySelection', this);
        return LeafletKillZoneIconEditMode;
    }

    /**
     * Called when the source map object was deleted by the user, while currently selecting enemies.
     * @private
     */
    _onMapObjectDeleted(mapObjectDeletedEvent: SignalEvent) {
        console.assert(this instanceof EditKillZoneEnemySelection, 'this is not a EditKillZoneEnemySelection', this);

        if (mapObjectDeletedEvent.data.object.id === this.sourceMapObject.id) {
            this.map.setMapState(null);
        }
    }


    start() {
        super.start();

        let self = this;

        // Register to all existing killzones so that we may find if there have been changes to them or not
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
        for (let key in killZoneMapObjectGroup.objects) {
            let killZone = killZoneMapObjectGroup.objects[key];

            // Keep track of all killzones that were ever changed
            killZone.register([KillZone.SIGNALS.KILLZONE_ENEMYADDED, KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED], this, function (killZoneChangedEvent) {
                let killZoneId = killZoneChangedEvent.context.id;
                if (!self._blackListedKillZoneIds.includes(killZoneId) && !self._changedKillZoneIds.includes(killZoneId)) {
                    self._changedKillZoneIds.push(killZoneId);
                }
            });
        }
    }

    stop() {
        super.stop();
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
        for (let key in killZoneMapObjectGroup.objects) {
            let killZone = killZoneMapObjectGroup.objects[key];

            killZone.unregister([KillZone.SIGNALS.KILLZONE_ENEMYADDED, KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED], this);
        }

        // Save all the killzones that were changed
        for (let i = 0; i < this._changedKillZoneIds.length; i++) {
            let killZone = killZoneMapObjectGroup.findMapObjectById(this._changedKillZoneIds[i]);
            // Null when the killzone was deleted already, or not created yet. Not `synced`: that is also false after a
            // failed request, and nothing else would save these changes
            killZone?.save();
        }

        // Not found by its id above
        if (this._changedKillZoneIds.includes(-1)) {
            killZoneMapObjectGroup.retryFailedCreate();
        }

        this.cleanup();
    }

    cleanup() {
        super.cleanup();

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
        killZoneMapObjectGroup.unregister(MapObjectGroup.SIGNALS.OBJECT_DELETED, this);

        // If there's any black listed killzones left - unreg from the end of their save
        for (let index in this._blackListedKillZoneIds) {
            if (this._blackListedKillZoneIds.hasOwnProperty(index)) {
                let killZoneId = this._blackListedKillZoneIds[index];
                let killZone = killZoneMapObjectGroup.findMapObjectById(killZoneId);
                if (killZone !== null) {
                    killZone.unregister([MapObject.SIGNALS.SAVE_SUCCESS, MapObject.SIGNALS.SAVE_ERROR], this);
                }
            }
        }
    }

    static isEnemySelectable(enemy: Enemy): boolean {
        // If it's looks stupid and it works it's not stupid
        let source = new KillZone(getState().getDungeonMap(), null);
        let result = (new EditKillZoneEnemySelection(getState().getDungeonMap(), source))._filter(source, enemy);
        source.cleanup();
        return result;
    }
}
