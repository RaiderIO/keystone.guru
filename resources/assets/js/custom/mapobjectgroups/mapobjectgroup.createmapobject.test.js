import {AdminDungeonFloorSwitchMarker} from '../admin/admindungeonfloorswitchmarker.ts';
import {AdminDungeonStart} from '../admin/admindungeonstart.ts';
import {AdminDungeonTransport} from '../admin/admindungeontransport.ts';
import {AdminEnemy} from '../admin/adminenemy.ts';
import {AdminEnemyForcesCheckpoint} from '../admin/adminenemyforcescheckpoint.ts';
import {AdminEnemyPack} from '../admin/adminenemypack.ts';
import {AdminEnemyPatrol} from '../admin/adminenemypatrol.ts';
import {FloorUnion} from '../admin/adminfloorunion.ts';
import {FloorUnionArea} from '../admin/adminfloorunionarea.ts';
import {AdminMapIcon} from '../admin/adminmapicon.ts';
import {AdminMountableArea} from '../admin/adminmountablearea.ts';
import {MapContext} from '../mapcontext/mapcontext.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.ts';
import {MapContextDungeonRouteSearch} from '../mapcontext/mapcontextdungeonroutesearch.ts';
import {MapContextLiveSession} from '../mapcontext/mapcontextlivesession.ts';
import {Arrow} from '../models/arrow.ts';
import {Brushline} from '../models/brushline.ts';
import {DungeonFloorSwitchMarker} from '../models/dungeonfloorswitchmarker.ts';
import {DungeonStart} from '../models/dungeonstart.ts';
import {DungeonTransport} from '../models/dungeontransport.ts';
import {Enemy} from '../models/enemy.ts';
import {EnemyForcesCheckpoint} from '../models/enemyforcescheckpoint.ts';
import {EnemyPack} from '../models/enemypack.ts';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {KillZone} from '../models/killzone.ts';
import {KillZonePath} from '../models/killzonepath.ts';
import {LiveSessionEnemy} from '../models/livesessionenemy.ts';
import {LiveSessionKillZone} from '../models/livesessionkillzone.ts';
import {MapIcon} from '../models/mapicon.ts';
import {MapIconAwakenedObelisk} from '../models/mapiconawakenedobelisk.ts';
import {MountableArea} from '../models/mountablearea.ts';
import {Path} from '../models/path.ts';
import {MapText} from '../models/maptext.ts';
import {Polygon} from '../models/polygon.ts';
import {PlayerPosition} from '../models/playerposition.ts';
import {SearchEnemy} from '../models/searchenemy.ts';
import {UserMousePosition} from '../models/usermouseposition.ts';
import {MapIconType} from '../models/static/mapicontype.ts';
import {Spell} from '../models/static/spell.ts';
import {rawMapContext} from '../../test/fixtures/rawMapContext.js';
import {ArrowMapObjectGroup} from './arrowmapobjectgroup.ts';
import {BrushlineMapObjectGroup} from './brushlinemapobjectgroup.ts';
import {DungeonFloorSwitchMarkerMapObjectGroup} from './dungeonfloorswitchmarkermapobjectgroup.ts';
import {DungeonStartMapObjectGroup} from './dungeonstartmapobjectgroup.ts';
import {DungeonTransportMapObjectGroup} from './dungeontransportmapobjectgroup.ts';
import {EnemyForcesCheckpointMapObjectGroup} from './enemyforcescheckpointmapobjectgroup.ts';
import {EnemyMapObjectGroup} from './enemymapobjectgroup.ts';
import {EnemyPackMapObjectGroup} from './enemypackmapobjectgroup.ts';
import {EnemyPatrolMapObjectGroup} from './enemypatrolmapobjectgroup.ts';
import {FloorUnionAreaMapObjectGroup} from './floorunionareamapobjectgroup.ts';
import {FloorUnionMapObjectGroup} from './floorunionmapobjectgroup.ts';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';
import {KillZonePathMapObjectGroup} from './killzonepathmapobjectgroup.ts';
import {MapIconMapObjectGroup} from './mapiconmapobjectgroup.ts';
import {MountableAreaMapObjectGroup} from './mountableareamapobjectgroup.ts';
import {PathMapObjectGroup} from './pathmapobjectgroup.ts';
import {PlayerPositionMapObjectGroup} from './playerpositionmapobjectgroup.ts';
import {MapTextMapObjectGroup} from './maptextmapobjectgroup.ts';
import {PolygonRouteMapObjectGroup} from './polygonroutemapobjectgroup.ts';
import {UserMousePositionMapObjectGroup} from './usermousepositionmapobjectgroup.ts';

// ---------------------------------------------------------------------------
// The map object groups and MapContext construct the model classes, and on the mapping page the admin classes, by
// their bare global name, which the browser resolves on window when the code runs. These tests pin that every such
// name reaches the class its module exports.
// ---------------------------------------------------------------------------

const MODEL_NAMES = [
    'Arrow', 'Brushline', 'DungeonFloorSwitchMarker', 'DungeonStart', 'DungeonTransport', 'Enemy', 'LiveSessionEnemy',
    'SearchEnemy', 'EnemyForcesCheckpoint', 'EnemyPack', 'EnemyPatrol', 'KillZone', 'LiveSessionKillZone', 'KillZonePath',
    'MapIcon', 'MapIconAwakenedObelisk', 'MapText', 'MountableArea', 'Path', 'PlayerPosition', 'Polygon', 'UserMousePosition',
    'AdminDungeonFloorSwitchMarker', 'AdminDungeonStart', 'AdminDungeonTransport', 'AdminEnemy', 'AdminEnemyForcesCheckpoint',
    'AdminEnemyPack', 'AdminEnemyPatrol', 'AdminMapIcon', 'AdminMountableArea', 'FloorUnion', 'FloorUnionArea',
];
const originalGetState = globalThis.getState;

afterEach(() => {
    globalThis.getState = originalGetState;
    vi.restoreAllMocks();
});

/**
 * @param {Object} mapContext
 * @param {boolean} isMapAdmin
 */
function givenState(mapContext, isMapAdmin = false) {
    globalThis.getState = () => ({
        isMapAdmin: () => isMapAdmin,
        getMapContext: () => mapContext,
    });
}

describe('MapObjectGroup._createMapObject', () => {
    it.each([
        ['Arrow', ArrowMapObjectGroup, Arrow, MapContextDungeonRoute, {}],
        ['Brushline', BrushlineMapObjectGroup, Brushline, MapContextDungeonRoute, {}],
        ['DungeonFloorSwitchMarker', DungeonFloorSwitchMarkerMapObjectGroup, DungeonFloorSwitchMarker, MapContextDungeonRoute, {}],
        ['DungeonStart', DungeonStartMapObjectGroup, DungeonStart, MapContextDungeonRoute, {}],
        ['DungeonTransport', DungeonTransportMapObjectGroup, DungeonTransport, MapContextDungeonRoute, {}],
        ['Enemy', EnemyMapObjectGroup, Enemy, MapContextDungeonRoute, {}],
        ['LiveSessionEnemy', EnemyMapObjectGroup, LiveSessionEnemy, MapContextLiveSession, {}],
        ['SearchEnemy', EnemyMapObjectGroup, SearchEnemy, MapContextDungeonRouteSearch, {}],
        ['EnemyForcesCheckpoint', EnemyForcesCheckpointMapObjectGroup, EnemyForcesCheckpoint, MapContextDungeonRoute, {}],
        ['EnemyPack', EnemyPackMapObjectGroup, EnemyPack, MapContextDungeonRoute, {}],
        ['EnemyPatrol', EnemyPatrolMapObjectGroup, EnemyPatrol, MapContextDungeonRoute, {}],
        ['KillZone', KillZoneMapObjectGroup, KillZone, MapContextDungeonRoute, {}],
        ['LiveSessionKillZone', KillZoneMapObjectGroup, LiveSessionKillZone, MapContextLiveSession, {}],
        ['KillZonePath', KillZonePathMapObjectGroup, KillZonePath, MapContextDungeonRoute, {}],
        ['MapIcon', MapIconMapObjectGroup, MapIcon, MapContextDungeonRoute, {}],
        ['MapIconAwakenedObelisk', MapIconMapObjectGroup, MapIconAwakenedObelisk, MapContextDungeonRoute,
            {mapIconType: {isAwakenedObelisk: () => true}}],
        ['MountableArea', MountableAreaMapObjectGroup, MountableArea, MapContextDungeonRoute, {}],
        ['Path', PathMapObjectGroup, Path, MapContextDungeonRoute, {}],
        ['PlayerPosition', PlayerPositionMapObjectGroup, PlayerPosition, MapContextDungeonRoute, {}],
        ['Polygon', PolygonRouteMapObjectGroup, Polygon, MapContextDungeonRoute, {}],
        ['MapText', MapTextMapObjectGroup, MapText, MapContextDungeonRoute, {}],
        ['UserMousePosition', UserMousePositionMapObjectGroup, UserMousePosition, MapContextDungeonRoute, {}],
        ['AdminDungeonFloorSwitchMarker', DungeonFloorSwitchMarkerMapObjectGroup, AdminDungeonFloorSwitchMarker, MapContextDungeonRoute, {}, true],
        ['AdminDungeonStart', DungeonStartMapObjectGroup, AdminDungeonStart, MapContextDungeonRoute, {}, true],
        ['AdminDungeonTransport', DungeonTransportMapObjectGroup, AdminDungeonTransport, MapContextDungeonRoute, {}, true],
        ['AdminEnemy', EnemyMapObjectGroup, AdminEnemy, MapContextDungeonRoute, {}, true],
        ['AdminEnemyForcesCheckpoint', EnemyForcesCheckpointMapObjectGroup, AdminEnemyForcesCheckpoint, MapContextDungeonRoute, {}, true],
        ['AdminEnemyPack', EnemyPackMapObjectGroup, AdminEnemyPack, MapContextDungeonRoute, {}, true],
        ['AdminEnemyPatrol', EnemyPatrolMapObjectGroup, AdminEnemyPatrol, MapContextDungeonRoute, {}, true],
        ['AdminMapIcon', MapIconMapObjectGroup, AdminMapIcon, MapContextDungeonRoute, {}, true],
        ['AdminMountableArea', MountableAreaMapObjectGroup, AdminMountableArea, MapContextDungeonRoute, {}, true],
        ['FloorUnion', FloorUnionMapObjectGroup, FloorUnion, MapContextDungeonRoute, {}, true],
        ['FloorUnionArea', FloorUnionAreaMapObjectGroup, FloorUnionArea, MapContextDungeonRoute, {}, true],
    ])('_createMapObject_givenItBuilds%s_constructsTheClassItsModuleExports', (name, Group, Model, MapContextClass, options, isMapAdmin = false) => {
        // Arrange
        givenState(Object.create(MapContextClass.prototype), isMapAdmin);
        expect(globalThis[name]).toBe(Model);
        const constructors = Object.fromEntries(MODEL_NAMES.map(modelName => [
            modelName,
            vi.spyOn(globalThis, modelName).mockImplementation(function (map, layer) {
                this.builtAs = modelName;
                this.layer = layer;
            }),
        ]));
        const map = {};
        const layer = {};
        const group = Object.create(Group.prototype);
        group.manager = {map: map};

        // Act
        const mapObject = group._createMapObject(layer, options);

        // Assert
        expect(mapObject.builtAs).toBe(name);
        expect(constructors[name]).toHaveBeenCalledTimes(1);
        expect(constructors[name]).toHaveBeenCalledWith(map, layer);
        expect(mapObject.layer).toBe(layer);
    });
});

describe('MapContext', () => {
    it('constructor_givenMapIconTypesAndSpells_buildsThemAsTheClassesTheirModulesExport', () => {
        // Arrange
        const raw = rawMapContext({
            static: {
                ...rawMapContext().static,
                mapIconTypes: [{id: 1, key: 'unknown'}, {id: 2, key: 'gateway'}],
                selectableSpells: [{id: 5, name: 'Bloodlust'}],
            },
        });

        // Act
        const mapContext = new MapContext(raw);

        // Assert
        expect(mapContext.getMapIconType(1)).toBeInstanceOf(MapIconType);
        expect(mapContext.getMapIconType(1).key).toBe('unknown');
        expect(mapContext.getSpells()[5]).toBeInstanceOf(Spell);
        expect(mapContext.getSpells()[5].name).toBe('Bloodlust');
    });
});
