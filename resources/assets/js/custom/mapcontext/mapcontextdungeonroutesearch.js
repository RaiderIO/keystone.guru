import {MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE} from '../constants.js';
import {getMapObjectGroup} from '../util.js';
import {MapContextDungeonExplore} from './mapcontextdungeonexplore.js';

export class MapContextDungeonRouteSearch extends MapContextDungeonExplore {

    setDungeonRoute(dungeonRoute) {
        if (this._options.dungeonRoute?.publicKey === dungeonRoute?.publicKey) {
            return;
        }

        this._options.dungeonRoute = dungeonRoute;

        for (let name of MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE) {
            getMapObjectGroup(name).reset().load();
        }

        getState().getDungeonMap().redrawMapContents();
    }

    getDungeonRoute() {
        return this._options.dungeonRoute;
    }

    /**
     * @returns {[]}
     */
    getPaths() {
        return this._options.dungeonRoute?.paths ?? [];
    }

    /**
     * @returns {[]}
     */
    getBrushlines() {
        return this._options.dungeonRoute?.brushlines ?? [];
    }

    /**
     * @returns {[]}
     */
    getArrows() {
        return this._options.dungeonRoute?.arrows ?? [];
    }

    /**
     * @returns {[]}
     */
    getKillZones() {
        return this._options.dungeonRoute?.killZones ?? [];
    }

    /**
     * @returns {[]}
     */
    getMapIcons() {
        // MapObjectGroup._getRawObjects() pins every raw object getter to the empty tuple type
        return /** @type {[]} */ (super.getMapIcons().concat(this._options.dungeonRoute?.mapIcons ?? []));
    }

    /**
     * @returns {[]}
     */
    getKillZonePaths() {
        return this._options.dungeonRoute?.killZonePaths ?? [];
    }
}
