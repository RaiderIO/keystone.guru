import {MapIcon} from '../models/mapicon.ts';
import type {DungeonMap} from '../dungeonmap.js';

export class AdminMapIcon extends MapIcon {

    // Actually this class is quite empty. But I'll have it anyway for any possible later additions.
    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {ignore_mapping_version_suffix: false});
    }
}
