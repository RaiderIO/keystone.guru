import {MapContextDungeonExplore} from './mapcontextdungeonexplore.ts';

/**
 * A read-only map of one dungeon that carries the map contexts of several routes, to draw them together.
 */
export class MapContextDungeonRouteCompare extends MapContextDungeonExplore {

    /**
     * @returns {Object[]} The routes' map contexts, in the order they are drawn in
     */
    getDungeonRoutes() {
        return this._options.dungeonRoutes ?? [];
    }
}
