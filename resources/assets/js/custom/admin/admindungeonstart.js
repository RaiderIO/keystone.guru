import {DungeonStart} from '../models/dungeonstart.ts';

export class AdminDungeonStart extends DungeonStart {
    constructor(map, layer) {
        super(map, layer);

        this.setSynced(false);
    }
}
