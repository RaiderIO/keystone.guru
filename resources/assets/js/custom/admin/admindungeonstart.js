import {DungeonStart} from '../models/dungeonstart.js';

export class AdminDungeonStart extends DungeonStart {
    constructor(map, layer) {
        super(map, layer);

        this.setSynced(false);
    }
}
