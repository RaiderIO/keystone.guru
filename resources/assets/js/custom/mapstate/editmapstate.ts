import {MapState} from './mapstate.ts';

export class EditMapState extends MapState {
    constructor(map: DungeonMap) {
        super(map);
    }

    getName() {
        return 'EditMapState';
    }

    shouldRebuildEnemyVisuals() {
        return true;
    }

    disablesTooltips() {
        return true;
    }

    start() {
        super.start();
        let self = this;
    }

    stop() {
        super.stop();
        let self = this;
    }
}