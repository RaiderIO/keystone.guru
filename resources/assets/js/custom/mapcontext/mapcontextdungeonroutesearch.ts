import {MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE} from '../constants.ts';
import {getMapObjectGroup} from '../util.ts';
import {MapContextDungeonExplore} from './mapcontextdungeonexplore.ts';
import type {KillZonePathSegment} from '../mapobjectgroups/killzonepathmapobjectgroup.ts';
import type {RemoteMapObject} from '../mapobjectgroups/mapobjectgroup.ts';
import type {MapContextDungeonExploreOptions} from './mapcontextdungeonexplore.ts';
import type {DungeonRouteProperties} from './mapcontextdungeonroute.ts';

export interface MapContextDungeonRouteSearchOptions extends MapContextDungeonExploreOptions {
    /** The route previewed on the map; the page itself loads without one */
    dungeonRoute?: DungeonRouteProperties | null;
}

export class MapContextDungeonRouteSearch extends MapContextDungeonExplore {
    declare _options: MapContextDungeonRouteSearchOptions;

    setDungeonRoute(dungeonRoute: DungeonRouteProperties | null) {
        if (this._options.dungeonRoute?.publicKey === dungeonRoute?.publicKey) {
            return;
        }

        this._options.dungeonRoute = dungeonRoute;

        for (let name of MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE) {
            getMapObjectGroup(name)!.reset().load();
        }

        getState().getDungeonMap().redrawMapContents();
    }

    getDungeonRoute(): DungeonRouteProperties | null | undefined {
        return this._options.dungeonRoute;
    }

    getPaths(): RemoteMapObject[] {
        return this._options.dungeonRoute?.paths ?? [];
    }

    getBrushlines(): RemoteMapObject[] {
        return this._options.dungeonRoute?.brushlines ?? [];
    }

    getArrows(): RemoteMapObject[] {
        return this._options.dungeonRoute?.arrows ?? [];
    }

    getPolygons(): RemoteMapObject[] {
        return this._options.dungeonRoute?.polygons ?? [];
    }

    getMapTexts(): RemoteMapObject[] {
        return this._options.dungeonRoute?.mapTexts ?? [];
    }

    getKillZones(): RemoteMapObject[] {
        return this._options.dungeonRoute?.killZones ?? [];
    }

    getMapIcons(): RemoteMapObject[] {
        return super.getMapIcons().concat(this._options.dungeonRoute?.mapIcons ?? []);
    }

    getKillZonePaths(): KillZonePathSegment[] {
        return this._options.dungeonRoute?.killZonePaths ?? [];
    }
}
