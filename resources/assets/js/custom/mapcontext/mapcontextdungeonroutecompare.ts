import {MapContextDungeonExplore} from './mapcontextdungeonexplore.ts';
import type {MapContextDungeonExploreOptions} from './mapcontextdungeonexplore.ts';
import type {DungeonRouteProperties} from './mapcontextdungeonroute.ts';

export interface MapContextDungeonRouteCompareOptions extends MapContextDungeonExploreOptions {
    dungeonRoutes?: DungeonRouteProperties[];
}

/**
 * A read-only map of one dungeon that carries the map contexts of several routes, to draw them together.
 */
export class MapContextDungeonRouteCompare extends MapContextDungeonExplore {
    declare _options: MapContextDungeonRouteCompareOptions;

    /**
     * @returns The routes' map contexts, in the order they are drawn in
     */
    getDungeonRoutes(): DungeonRouteProperties[] {
        return this._options.dungeonRoutes ?? [];
    }
}
