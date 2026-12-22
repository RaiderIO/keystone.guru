import {MessageHandler} from '../../../messagehandler.ts';
import {NpcChangedMessage} from '../../../../message/listen/models/npc/changed.ts';
import type {Npc} from '../../../../../../types/mapping.d.ts';
import type {NpcChangedPayload} from '../../../../../../types/echo.d.ts';

export class NpcChangedHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, NpcChangedMessage.getName());
    }


    onReceive(e: NpcChangedPayload) {
        super.onReceive(e);
        let mapContext = getState().getMapContext() as MapContextMappingVersion;
        let isNpcUpdatedForUs = !e.removed_from_dungeon;

        // The broadcast goes to every locale at once, so it carries the translation key of the name
        (e.model as Npc).name = lang.get((e.model as Npc).name);

        // Remove any existing NPC - if the npc was just renamed to a new id (e.old_npc_id),
        // its old raw entry is keyed under that old id and needs removing too
        mapContext.removeRawNpcById(e.model.id);
        if (e.old_npc_id !== null && e.old_npc_id !== undefined) {
            mapContext.removeRawNpcById(e.old_npc_id);
        }

        // Do not add the npc does not belong to this dungeon
        if (isNpcUpdatedForUs) {
            // Add the new NPC
            mapContext.addRawNpc(e.model as Npc);
        }


        // Redraw all enemies that have this npc so that we're up-to-date. An enemy may still be
        // holding the npc's old id in memory if it was just renamed (the DB rows were already
        // remapped server-side, but connected clients were never told).
        let enemyMapObjectGroup = this.echo.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];
            if (enemy.npc_id === e.model.id || (e.old_npc_id !== null && e.old_npc_id !== undefined && enemy.npc_id === e.old_npc_id)) {
                // The npc payload from this live-update broadcast never carries enemy_forces
                // (it's scoped per mapping version, not per dungeon), so preserve whatever the
                // enemy already had instead of letting setNpc() zero it out
                let enemyForces = enemy.enemy_forces;
                let enemyForcesTeeming = enemy.enemy_forces_teeming;

                // Re-assign the enemy if it was just updated, unassign it if is no longer available
                enemy.setNpc(isNpcUpdatedForUs ? e.model as Npc : null);

                if (isNpcUpdatedForUs) {
                    enemy.enemy_forces = enemyForces;
                    enemy.enemy_forces_teeming = enemyForcesTeeming;
                }

                enemy.visual!.refresh();
            }

            enemy.setSynced(true);
        }
    }
}
