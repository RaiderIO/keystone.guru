import {showErrorNotification, showUndoableNotification} from '../../../layouts/app.ts';
import {KillZoneMapObjectGroup} from '../../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {EditKillZoneEnemySelection} from '../../../../mapstate/enemyselection/editkillzoneenemyselection.ts';
import type {Enemy} from '../../../../models/enemy.ts';
import type {KillZone} from '../../../../models/killzone.ts';
import type {RememberedPull} from '../../../../mapobjectgroups/killzonemapobjectgroup.ts';
import type {SignalEvent} from '../../../../signalable.ts';

/**
 * Offers to undo the two changes to pulls that are easily made by accident: a click that takes enemies from another pull,
 * and deleting a pull.
 */
export class PullUndo {

    declare map: DungeonMap;

    constructor(map: DungeonMap) {
        this.map = map;
    }

    activate() {
        this._getKillZoneMapObjectGroup().register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESTAKEN, this, (enemiesTakenEvent: SignalEvent) => {
            this._offerGiveBack(enemiesTakenEvent.data.killZone, enemiesTakenEvent.data.takenEnemies);
        });
    }

    /**
     * Call it before the pull is deleted.
     * @returns Reports that the pull was deleted, and offers to make it again.
     */
    prepareRestore(killZone: KillZone): () => void {
        let index = killZone.getIndex();
        let rememberedPull = this._getKillZoneMapObjectGroup().rememberPull(killZone);

        return () => showUndoableNotification(
            lang.get('js.pull_deleted', {index: index}),
            () => this._restore(rememberedPull)
        );
    }

    /**
     * @private
     */
    _restore(rememberedPull: RememberedPull): boolean {
        let killZone = this._getKillZoneMapObjectGroup().restorePull(rememberedPull);
        if (killZone === null) {
            return false;
        }

        // Selected like any new pull, unless the user is busy with something else by now
        if (this.map.getMapState() === null) {
            this.map.setMapState(new EditKillZoneEnemySelection(this.map, killZone));
        }

        return true;
    }

    /**
     * @private
     */
    _offerGiveBack(killZone: KillZone, takenEnemies: Map<KillZone, Enemy[]>) {
        let from = [...takenEnemies.keys()].map(losingKillZone => losingKillZone.getIndex()).sort((a, b) => a - b);

        showUndoableNotification(
            lang.get(from.length === 1 ? 'js.pull_enemies_moved' : 'js.pull_enemies_moved_from_many', {
                from: from.join(', '),
                to: killZone.getIndex(),
            }),
            () => this._giveBack(killZone, takenEnemies)
        );
    }

    /**
     * Gives the enemies back to the pulls they were taken from, except those that somebody has put in a third pull.
     * @private
     */
    _giveBack(killZone: KillZone, takenEnemies: Map<KillZone, Enemy[]>): boolean {
        let killZoneMapObjectGroup = this._getKillZoneMapObjectGroup();
        if (killZoneMapObjectGroup.warnIfRouteReplaced()) {
            return false;
        }

        let changedKillZones: KillZone[] = [];
        for (let [losingKillZone, enemies] of takenEnemies) {
            let enemiesToGiveBack = enemies.filter(enemy => [null, killZone].includes(enemy.getKillZone()));
            // A deleted pull stays in memory, but cannot get its enemies back
            if (enemiesToGiveBack.length > 0 && killZoneMapObjectGroup.findMapObjectById(losingKillZone.id) !== null) {
                losingKillZone.addEnemies(enemiesToGiveBack);
                changedKillZones.push(losingKillZone);
            }
        }

        if (changedKillZones.length === 0) {
            showErrorNotification(lang.get('js.pull_undo_failed'));
            return true;
        }

        // Not left to the enemy selection: there may be none by now, and it ignores a pull whose save has not ended yet
        for (let changedKillZone of [killZone, ...changedKillZones]) {
            // Null for a pull that was deleted, or is not created yet: that one is saved again once it is
            killZoneMapObjectGroup.findMapObjectById(changedKillZone.id)?.save();
        }

        return true;
    }

    /**
     * @private
     */
    _getKillZoneMapObjectGroup(): KillZoneMapObjectGroup {
        return this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
    }
}
