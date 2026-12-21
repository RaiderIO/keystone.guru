import {MAP_OBJECT_GROUP_ARROW, MAP_OBJECT_GROUP_BRUSHLINE, MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER, MAP_OBJECT_GROUP_DUNGEON_START, MAP_OBJECT_GROUP_DUNGEON_TRANSPORT, MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT, MAP_OBJECT_GROUP_ENEMY_PACK, MAP_OBJECT_GROUP_ENEMY_PATROL, MAP_OBJECT_GROUP_FLOOR_UNION, MAP_OBJECT_GROUP_FLOOR_UNION_AREA, MAP_OBJECT_GROUP_KILLZONE, MAP_OBJECT_GROUP_KILLZONE_PATH, MAP_OBJECT_GROUP_MAPICON, MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK, MAP_OBJECT_GROUP_MOUNTABLE_AREA, MAP_OBJECT_GROUP_PATH, MAP_OBJECT_GROUP_PLAYER_POSITION, MAP_OBJECT_GROUP_USER_MOUSE_POSITION, MAP_OBJECT_GROUP_WALK_GRAPH} from '../constants.ts';
import {Signalable} from '../signalable.ts';
import {MapObjectGroup} from './mapobjectgroup.js';
import {BrushlineMapObjectGroup} from './brushlinemapobjectgroup.js';
import {ArrowMapObjectGroup} from './arrowmapobjectgroup.js';
import {DungeonFloorSwitchMarkerMapObjectGroup} from './dungeonfloorswitchmarkermapobjectgroup.js';
import {DungeonStartMapObjectGroup} from './dungeonstartmapobjectgroup.js';
import {DungeonTransportMapObjectGroup} from './dungeontransportmapobjectgroup.js';
import {EnemyMapObjectGroup} from './enemymapobjectgroup.js';
import {EnemyPackMapObjectGroup} from './enemypackmapobjectgroup.js';
import {EnemyPatrolMapObjectGroup} from './enemypatrolmapobjectgroup.js';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.js';
import {KillZonePathMapObjectGroup} from './killzonepathmapobjectgroup.js';
import {PathMapObjectGroup} from './pathmapobjectgroup.js';
import {MapIconMapObjectGroup} from './mapiconmapobjectgroup.js';
import {UserMousePositionMapObjectGroup} from './usermousepositionmapobjectgroup.js';
import {PlayerPositionMapObjectGroup} from './playerpositionmapobjectgroup.js';
import {MountableAreaMapObjectGroup} from './mountableareamapobjectgroup.js';
import {EnemyForcesCheckpointMapObjectGroup} from './enemyforcescheckpointmapobjectgroup.js';
import {FloorUnionMapObjectGroup} from './floorunionmapobjectgroup.js';
import {FloorUnionAreaMapObjectGroup} from './floorunionareamapobjectgroup.js';
import {WalkGraphMapObjectGroup} from './walkgraphmapobjectgroup.js';

export class MapObjectGroupManager extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        LOADED: 'loaded',
        UPDATED: 'updated',
    });

    /**
     *
     * @param {DungeonMap} map
     * @param {Array} mapObjectGroupNames
     */
    constructor(map, mapObjectGroupNames) {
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
     * @param name
     * @returns {*}
     * @private
     */
    _createMapObjectGroup(name) {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);
        console.assert(name !== MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK, 'unable to create map object group for ' + name, this);

        let isMapAdmin = getState().isMapAdmin();

        // Group name -> factory. Built inside the method so class load order doesn't matter. The second
        // constructor argument is whether the group's objects are editable here: mapping-owned groups are
        // editable for admins, route-owned groups for everyone BUT admins, and map icons always (they
        // exist on both sides).
        let factories = {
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
            [MAP_OBJECT_GROUP_MAPICON]: () => new MapIconMapObjectGroup(this, true),
            [MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER]: () => new DungeonFloorSwitchMarkerMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_DUNGEON_START]: () => new DungeonStartMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_DUNGEON_TRANSPORT]: () => new DungeonTransportMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT]: () => new EnemyForcesCheckpointMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_MOUNTABLE_AREA]: () => new MountableAreaMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_FLOOR_UNION]: () => new FloorUnionMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_FLOOR_UNION_AREA]: () => new FloorUnionAreaMapObjectGroup(this, isMapAdmin),
            [MAP_OBJECT_GROUP_WALK_GRAPH]: () => new WalkGraphMapObjectGroup(this, this.map.options.walkGraphLayerStyle),
        };

        let result = factories.hasOwnProperty(name) ? factories[name]() : null;

        console.assert(result !== null, `Unable to find map object group ${name}`, this);

        return result;
    }

    /**
     * Get the names of all loaded map object groups.
     * @returns {Array}
     * @private
     */
    _getLoadedNames() {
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
     * @param {string} name One of the MAP_OBJECT_GROUP_* constants.
     * @returns {MapObjectGroup|null} Null when this map has no such map object group.
     */
    getByName(name) {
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
     *
     * @returns {UserMousePositionMapObjectGroup|null}
     */
    getUserMousePositionMapObjectGroup() {
        return /** @type {UserMousePositionMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_USER_MOUSE_POSITION));
    }

    /**
     * @returns {EnemyPatrolMapObjectGroup|null}
     */
    getEnemyPatrolMapObjectGroup() {
        return /** @type {EnemyPatrolMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_ENEMY_PATROL));
    }

    /**
     * @returns {EnemyMapObjectGroup|null}
     */
    getEnemyMapObjectGroup() {
        return /** @type {EnemyMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_ENEMY));
    }

    /**
     * @returns {EnemyPackMapObjectGroup|null}
     */
    getEnemyPackMapObjectGroup() {
        return /** @type {EnemyPackMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_ENEMY_PACK));
    }

    /**
     * @returns {EnemyForcesCheckpointMapObjectGroup|null}
     */
    getEnemyForcesCheckpointMapObjectGroup() {
        return /** @type {EnemyForcesCheckpointMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT));
    }

    /**
     * @returns {PathMapObjectGroup|null}
     */
    getPathMapObjectGroup() {
        return /** @type {PathMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_PATH));
    }

    /**
     * @returns {DungeonFloorSwitchMarkerMapObjectGroup|null}
     */
    getDungeonFloorSwitchMarkerMapObjectGroup() {
        return /** @type {DungeonFloorSwitchMarkerMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER));
    }

    /**
     * @returns {DungeonStartMapObjectGroup|null}
     */
    getDungeonStartMapObjectGroup() {
        return /** @type {DungeonStartMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_DUNGEON_START));
    }

    /**
     * @returns {DungeonTransportMapObjectGroup|null}
     */
    getDungeonTransportMapObjectGroup() {
        return /** @type {DungeonTransportMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_DUNGEON_TRANSPORT));
    }

    /**
     * @returns {BrushlineMapObjectGroup|null}
     */
    getBrushlineMapObjectGroup() {
        return /** @type {BrushlineMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_BRUSHLINE));
    }

    /**
     * @returns {ArrowMapObjectGroup|null}
     */
    getArrowMapObjectGroup() {
        return /** @type {ArrowMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_ARROW));
    }

    /**
     * @returns {MapIconMapObjectGroup|null}
     */
    getMapIconMapObjectGroup() {
        return /** @type {MapIconMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_MAPICON));
    }

    /**
     * @returns {KillZoneMapObjectGroup|null}
     */
    getKillZoneMapObjectGroup() {
        return /** @type {KillZoneMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_KILLZONE));
    }

    /**
     * @returns {KillZonePathMapObjectGroup|null}
     */
    getKillZonePathMapObjectGroup() {
        return /** @type {KillZonePathMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_KILLZONE_PATH));
    }

    /**
     * @returns {MountableAreaMapObjectGroup|null}
     */
    getMountableAreaMapObjectGroup() {
        return /** @type {MountableAreaMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_MOUNTABLE_AREA));
    }

    /**
     * @returns {FloorUnionMapObjectGroup|null}
     */
    getFloorUnionMapObjectGroup() {
        return /** @type {FloorUnionMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_FLOOR_UNION));
    }

    /**
     * @returns {FloorUnionAreaMapObjectGroup|null}
     */
    getFloorUnionAreaMapObjectGroup() {
        return /** @type {FloorUnionAreaMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_FLOOR_UNION_AREA));
    }

    /**
     * @returns {WalkGraphMapObjectGroup|null}
     */
    getWalkGraphMapObjectGroup() {
        return /** @type {WalkGraphMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_WALK_GRAPH));
    }

    /**
     * @returns {PlayerPositionMapObjectGroup|null}
     */
    getPlayerPositionMapObjectGroup() {
        return /** @type {PlayerPositionMapObjectGroup|null} */ (this.getByName(MAP_OBJECT_GROUP_PLAYER_POSITION));
    }

    /**
     * Set the visibility of a map object group.
     * @param objectGroupName object The name of the group to hide/show.
     * @param visible boolean True to display, false to hide.
     */
    setVisibility(objectGroupName, visible) {
        console.assert(this instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);

        let objectGroup = this.getByName(objectGroupName);
        console.assert(objectGroup instanceof MapObjectGroup, 'objectGroup is not a MapObjectGroup', objectGroup);

        objectGroup.setVisibility(visible);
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
