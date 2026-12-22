import {MapObjectMapState} from './mapobjectmapstate.ts';

export class RaidMarkerSelectMapState extends MapObjectMapState<Enemy> {
    constructor(map: DungeonMap, sourceMapObject: Enemy) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'RaidMarkerSelectMapState';
    }

    /**
     * The raid marker circle menu is drawn on top of the enemy it belongs to, so any enemy tooltip -
     * the source enemy's own, or a neighbour's when the mouse passes over it on its way to a menu
     * item - covers the menu the user is aiming at (#3703).
     * @inheritDoc
     */
    disablesTooltips() {
        return true;
    }
}
