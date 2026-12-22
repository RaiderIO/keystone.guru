import {MapContext} from './mapcontext.ts';
import type {Npc} from '../../types/mapping.d.ts';
import type {MapContextOptions} from './mapcontext.ts';

export class MapContextMappingVersion extends MapContext {
    constructor(options: MapContextOptions) {
        super(options);
    }

    /**
     * When mapping a dungeon assume we have all affixes so things show up properly
     */
    hasAffix(affix: string): boolean {
        return true;
    }

    /**
     * Adds a new raw NPC to the map context
     */
    addRawNpc(model: Npc) {
        console.assert(this instanceof MapContextMappingVersionEdit, 'this is not a MapContextMappingVersionEdit', this);

        // Mirror the constructor's enrichment (see MapContext) since this npc wasn't part of the
        // initial dungeonNpcs/npcEnemyForces matching pass
        for (let i = 0; i < this._options.npcEnemyForces.length; i++) {
            if (this._options.npcEnemyForces[i].id === model.id) {
                model.enemy_forces = this._options.npcEnemyForces[i].enemy_forces;
                break;
            }
        }

        this._options.dungeonNpcs.push(model);

        this.signal(MapContext.SIGNALS.NPC_ADDED, {npc: model});
    }

    /**
     * Removes a raw NPC by its ID
     */
    removeRawNpcById(id: number) {
        console.assert(this instanceof MapContextMappingVersionEdit, 'this is not a MapContextMappingVersionEdit', this);

        for (let index in this._options.dungeonNpcs) {
            if (this._options.dungeonNpcs.hasOwnProperty(index)) {
                let rawNpc = this._options.dungeonNpcs[index];
                if (rawNpc.id === id) {
                    // Remove it
                    let removed = this._options.dungeonNpcs.splice(index as unknown as number, 1);

                    this.signal(MapContext.SIGNALS.NPC_REMOVED, {npc: removed[0]});
                    break;
                }
            }
        }
    }

    getPublicKey(): string {
        return 'admin';
    }

    /**
     * @inheritDoc
     **/
    getTeeming() {
        return true;
    }

    /**
     * We are both seasonal indexes at once.
     */
    getSeasonalIndex(): number | null {
        return null;
    }

    getTeamId(): number {
        return -1;
    }
}
