import {EnemyPack} from '../models/enemypack.ts';
import type {DungeonMap} from '../dungeonmap.ts';

export class AdminEnemyPack extends EnemyPack {

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer);

        this.setSynced(false);
    }


    isEditableByPopup(): boolean {
        return true;
    }

    localDelete(massDelete: boolean = false): void {
        super.localDelete(massDelete);

        // Add all the enemies in said pack to the toggle display
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            // Detach all enemies from this pack if it's deleted
            if (enemy.enemy_pack_id === this.id) {
                enemy.enemy_pack_id = null;
                enemy.save();
            }
        }
    }
}
