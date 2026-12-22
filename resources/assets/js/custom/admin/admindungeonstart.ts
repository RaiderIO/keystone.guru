import {DungeonStart} from '../models/dungeonstart.ts';
import type {DungeonMap} from '../dungeonmap.js';

export class AdminDungeonStart extends DungeonStart {
    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        this.setSynced(false);
    }
}
