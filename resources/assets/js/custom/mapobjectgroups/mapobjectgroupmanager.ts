import {MAP_OBJECT_GROUP_ARROW, MAP_OBJECT_GROUP_BRUSHLINE, MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER, MAP_OBJECT_GROUP_DUNGEON_START, MAP_OBJECT_GROUP_DUNGEON_TRANSPORT, MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT, MAP_OBJECT_GROUP_ENEMY_PACK, MAP_OBJECT_GROUP_ENEMY_PATROL, MAP_OBJECT_GROUP_FLOOR_UNION, MAP_OBJECT_GROUP_FLOOR_UNION_AREA, MAP_OBJECT_GROUP_KILLZONE, MAP_OBJECT_GROUP_KILLZONE_PATH, MAP_OBJECT_GROUP_MAPICON, MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK, MAP_OBJECT_GROUP_MAP_TEXT, MAP_OBJECT_GROUP_MOUNTABLE_AREA, MAP_OBJECT_GROUP_PATH, MAP_OBJECT_GROUP_PLAYER_POSITION, MAP_OBJECT_GROUP_POLYGON, MAP_OBJECT_GROUP_USER_MOUSE_POSITION, MAP_OBJECT_GROUP_WALK_GRAPH} from '../constants.ts';
import {Signalable} from '../signalable.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import {BrushlineMapObjectGroup} from './brushlinemapobjectgroup.ts';
import {ArrowMapObjectGroup} from './arrowmapobjectgroup.ts';
import {PolygonRouteMapObjectGroup} from './polygonroutemapobjectgroup.ts';
import {MapTextMapObjectGroup} from './maptextmapobjectgroup.ts';
import {DungeonFloorSwitchMarkerMapObjectGroup} from './dungeonfloorswitchmarkermapobjectgroup.ts';
import {DungeonStartMapObjectGroup} from './dungeonstartmapobjectgroup.ts';
import {DungeonTransportMapObjectGroup} from './dungeontransportmapobjectgroup.ts';
import {EnemyMapObjectGroup} from './enemymapobjectgroup.ts';
import {EnemyPackMapObjectGroup} from './enemypackmapobjectgroup.ts';
import {EnemyPatrolMapObjectGroup} from './enemypatrolmapobjectgroup.ts';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';
import {KillZonePathMapObjectGroup} from './killzonepathmapobjectgroup.ts';
import {PathMapObjectGroup} from './pathmapobjectgroup.ts';
import {MapIconMapObjectGroup} from './mapiconmapobjectgroup.ts';
import {UserMousePositionMapObjectGroup} from './usermousepositionmapobjectgroup.ts';
import {PlayerPositionMapObjectGroup} from './playerpositionmapobjectgroup.ts';
import {MountableAreaMapObjectGroup} from './mountableareamapobjectgroup.ts';
import {EnemyForcesCheckpointMapObjectGroup} from './enemyforcescheckpointmapobjectgroup.ts';
import {FloorUnionMapObjectGroup} from './floorunionmapobjectgroup.ts';
import {FloorUnionAreaMapObjectGroup} from './floorunionareamapobjectgroup.ts';
import {WalkGraphMapObjectGroup} from './walkgraphmapobjectgroup.ts';

export class MapObjectGroupManager extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        LOADED: 'loaded',
        UPDATED: 'updated',
    });

    declare map: DungeonMap;
    declare _loaded: boolean;
    declare mapObjectGroups: MapObjectGroup[];

    constructor(map: DungeonMap, mapObjectGroupNames: string[]) {
        super();
        let self = this;

        this.map = map;

        this._loaded = false;

        this.mapObjectGroups = [];
        for (let i = 0; i < mapObjectGroupNames.length; i++) {
            this.mapObjectGroups.push(this._createMapObjectGroup(mapObjectGroupNames[i]));
        }

        this.map.register(DungeonMap.SIGNALS.MAP_REFRESH, this, function () {
            try {
                if (!self._loaded) {
                    self._loadMapObjectGroups();
                }
                self._updateMapObjectGroups();
            } catch (e) {
                console.error(e);
            }
        });
    }

    /**
     * Creates a map object group based off a passed name.
     * @private
     */
    _createMapObjectGroup(name: string): MapObjectGroup {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);
        console.assert(name !== MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK, 'unable to create map object group for ' + name, this);

        let isMapAdmin = getState().isMapAdmin();

        // Group name -> factory. Built inside the method so class load order doesn't matter. The second
        // constructor argument is whether the group's objects are editable here: mapping-owned groups are
        // editable for admins, route-owned groups for everyone BUT admins, and map icons always (they
        // exist on both sides).
        let factories: Record<string, () => MapObjectGroup> = {
            [MAP_OBJECT_GROUP_USER_MOUSE_POSITION]: () => new UserMousePositionMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_PLAYER_POSITION]: () => new PlayerPositionMapObjectGroup(this, false),
            [MAP_OBJECT_GROUP_ENEMY]: () => new EnemyMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_ENEMY_PATROL]: () => new EnemyPatrolMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_ENEMY_PACK]: () => new EnemyPackMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_PATH]: () => new PathMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_KILLZONE]: () => new KillZoneMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_KILLZONE_PATH]: () => new KillZonePathMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_BRUSHLINE]: () => new BrushlineMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_ARROW]: () => new ArrowMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_POLYGON]: () => new PolygonRouteMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_MAP_TEXT]: () => new MapTextMapObjectGroup(this, !isMapAdmin),
            [MAP_OBJECT_GROUP_MAPICON]: () => new MapIconMapObjectGroup(this, true),
            [MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER]: () => new DungeonFloorSwitchMarkerMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_DUNGEON_START]: () => new DungeonStartMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_DUNGEON_TRANSPORT]: () => new DungeonTransportMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT]: () => new EnemyForcesCheckpointMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_MOUNTABLE_AREA]: () => new MountableAreaMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_FLOOR_UNION]: () => new FloorUnionMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_FLOOR_UNION_AREA]: () => new FloorUnionAreaMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_WALK_GRAPH]: () => new WalkGraphMapObjectGroup(this, this.map.options.walkGraphLayerStyle!),
        };

        let result = factories.hasOwnProperty(name) ? factories[name]() : null;

        console.assert(result !== null, `Unable to find map object group ${name}`, this);

        return result!;
    }

    /**
     * Get the names of all loaded map object groups.
     * @private
     */
    _getLoadedNames(): string[] {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);

        let result = [];
        for (let i = 0; i < this.mapObjectGroups.length; i++) {
            let names = this.mapObjectGroups[i].names;
            for (let j = 0; j < names.length; j++) {
                result.push(names[j]);
            }
        }

        return result;
    }

    /**
     * Retrieves a map object group by its name. Prefer the named accessors below when the name is known up front.
     *
     * A group is absent when the page suppressed it through its hiddenMapObjectGroups option, and while the
     * constructor is still creating the groups: a group cannot see one that comes after it in
     * MAP_OBJECT_GROUP_NAMES from inside its own constructor.
     *
     * @param name One of the MAP_OBJECT_GROUP_* constants.
     * @returns Null when this map has no such map object group.
     */
    getByName(name: string): MapObjectGroup | null {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);

        let result = null;
        for (let i = 0; i < this.mapObjectGroups.length; i++) {
            if (this.mapObjectGroups[i].names.includes(name)) {
                result = this.mapObjectGroups[i];
                break;
            }
        }

        return result;
    }

    /**
     * Named accessors, one for each entry of MAP_OBJECT_GROUP_NAMES. Each returns null when this map has no
     * such group, exactly like getByName().
     *
     * MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK deliberately has none: it is an alias that resolves to the map
     * icon group through its multi-name registration, not a group of its own.
     */
    getUserMousePositionMapObjectGroup(): UserMousePositionMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_USER_MOUSE_POSITION) as UserMousePositionMapObjectGroup | null;
    }

    getEnemyPatrolMapObjectGroup(): EnemyPatrolMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_ENEMY_PATROL) as EnemyPatrolMapObjectGroup | null;
    }

    getEnemyMapObjectGroup(): EnemyMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_ENEMY) as EnemyMapObjectGroup | null;
    }

    getEnemyPackMapObjectGroup(): EnemyPackMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_ENEMY_PACK) as EnemyPackMapObjectGroup | null;
    }

    getEnemyForcesCheckpointMapObjectGroup(): EnemyForcesCheckpointMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT) as EnemyForcesCheckpointMapObjectGroup | null;
    }

    getPathMapObjectGroup(): PathMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_PATH) as PathMapObjectGroup | null;
    }

    getDungeonFloorSwitchMarkerMapObjectGroup(): DungeonFloorSwitchMarkerMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER) as DungeonFloorSwitchMarkerMapObjectGroup | null;
    }

    getDungeonStartMapObjectGroup(): DungeonStartMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_DUNGEON_START) as DungeonStartMapObjectGroup | null;
    }

    getDungeonTransportMapObjectGroup(): DungeonTransportMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_DUNGEON_TRANSPORT) as DungeonTransportMapObjectGroup | null;
    }

    getBrushlineMapObjectGroup(): BrushlineMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_BRUSHLINE) as BrushlineMapObjectGroup | null;
    }

    getArrowMapObjectGroup(): ArrowMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_ARROW) as ArrowMapObjectGroup | null;
    }

    getPolygonRouteMapObjectGroup(): PolygonRouteMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_POLYGON) as PolygonRouteMapObjectGroup | null;
    }

    getMapTextMapObjectGroup(): MapTextMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_MAP_TEXT) as MapTextMapObjectGroup | null;
    }

    getMapIconMapObjectGroup(): MapIconMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_MAPICON) as MapIconMapObjectGroup | null;
    }

    getKillZoneMapObjectGroup(): KillZoneMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_KILLZONE) as KillZoneMapObjectGroup | null;
    }

    getKillZonePathMapObjectGroup(): KillZonePathMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_KILLZONE_PATH) as KillZonePathMapObjectGroup | null;
    }

    getMountableAreaMapObjectGroup(): MountableAreaMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_MOUNTABLE_AREA) as MountableAreaMapObjectGroup | null;
    }

    getFloorUnionMapObjectGroup(): FloorUnionMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_FLOOR_UNION) as FloorUnionMapObjectGroup | null;
    }

    getFloorUnionAreaMapObjectGroup(): FloorUnionAreaMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_FLOOR_UNION_AREA) as FloorUnionAreaMapObjectGroup | null;
    }

    getWalkGraphMapObjectGroup(): WalkGraphMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_WALK_GRAPH) as WalkGraphMapObjectGroup | null;
    }

    getPlayerPositionMapObjectGroup(): PlayerPositionMapObjectGroup | null {
        return this.getByName(MAP_OBJECT_GROUP_PLAYER_POSITION) as PlayerPositionMapObjectGroup | null;
    }

    /**
     * Set the visibility of a map object group.
     * @param objectGroupName The name of the group to hide/show.
     * @param visible True to display, false to hide.
     */
    setVisibility(objectGroupName: string, visible: boolean) {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);

        let objectGroup = this.getByName(objectGroupName);
        console.assert(objectGroup instanceof MapObjectGroup, 'objectGroup is not a MapObjectGroup', objectGroup);

        objectGroup!.setVisibility(visible);
    }

    /**
     * Refreshes the objects that are displayed on the map based on the current dungeon & selected floor.
     */
    _loadMapObjectGroups() {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);

        for (let i = 0; i < this.mapObjectGroups.length; i++) {
            this.mapObjectGroups[i].load();
        }

        this._loaded = true;
        this.signal(MapObjectGroupManager.SIGNALS.LOADED);
    }

    /**
     * Update
     * @private
     */
    _updateMapObjectGroups() {
        for (let i = 0; i < this.mapObjectGroups.length; i++) {
            this.mapObjectGroups[i].update();
        }

        this.signal(MapObjectGroupManager.SIGNALS.UPDATED);
    }
}
