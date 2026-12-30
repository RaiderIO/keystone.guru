import {MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE} from '../constants.ts';
import {getMapObjectGroup} from '../util.ts';
import {MapContextDungeonExplore} from './mapcontextdungeonexplore.ts';
import type {
    ArrowPayload,
    BrushlinePayload,
    KillZonePathSegmentPayload,
    KillZonePayload,
    MapIconPayload,
    MapTextPayload,
    PathPayload,
    PolygonPayload,
} from '../../types/map-payload.d.ts';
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

    getPaths(): PathPayload[] {
        return this._options.dungeonRoute?.paths ?? [];
    }

    getBrushlines(): BrushlinePayload[] {
        return this._options.dungeonRoute?.brushlines ?? [];
    }

    getArrows(): ArrowPayload[] {
        return this._options.dungeonRoute?.arrows ?? [];
    }

    getPolygons(): PolygonPayload[] {
        return this._options.dungeonRoute?.polygons ?? [];
    }

    getMapTexts(): MapTextPayload[] {
        return this._options.dungeonRoute?.mapTexts ?? [];
    }

    getKillZones(): KillZonePayload[] {
        return this._options.dungeonRoute?.killZones ?? [];
    }

    getMapIcons(): MapIconPayload[] {
        return super.getMapIcons().concat(this._options.dungeonRoute?.mapIcons ?? []);
    }

    getKillZonePaths(): KillZonePathSegmentPayload[] {
        return this._options.dungeonRoute?.killZonePaths ?? [];
    }
}
