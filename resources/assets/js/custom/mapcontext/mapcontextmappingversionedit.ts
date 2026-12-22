import {MapContextMappingVersion} from './mapcontextmappingversion.ts';
import type {Floor} from '../../types/mapping.d.ts';
import type {RemoteMapObject} from '../mapobjectgroups/mapobjectgroup.ts';
import type {MapContextOptions, SelectValue} from './mapcontext.ts';

export interface MapContextMappingVersionEditOptions extends MapContextOptions {
    /** Every dungeon, with its untranslated name */
    dungeonSelectValues?: SelectValue[];
    /** Every floor of the dungeon, also the ones the editor does not show */
    floors?: Floor[];
    /** Left out when MDT's Lua cannot be read, see ListsEnemies.php */
    enemies?: {enemies: RemoteMapObject[], enemiesMdt: RemoteMapObject[]};
}

export class MapContextMappingVersionEdit extends MapContextMappingVersion {
    declare _options: MapContextMappingVersionEditOptions;

    constructor(options: MapContextMappingVersionEditOptions) {
        super(options);
    }

    getMdtEnemies(): RemoteMapObject[] {
        return this._options.enemies?.enemiesMdt ?? [];
    }

    /**
     * Looks through every floor of the dungeon, not only the ones the editor can show: a floor union or floor switch
     * marker on the facade points at floors that are hidden while editing on the facade, and vice versa.
     *
     * @inheritDoc
     */
    getFloorById(floorId: number): Floor | false {
        return this._getAllFloors().find(floor => floor.id === floorId) ?? false;
    }

    /**
     * @inheritDoc
     */
    getFloorSelectValues(excludeFloorId: number | null = null): SelectValue[] {
        return this._getAllFloors()
            .filter(floor => floor.id !== excludeFloorId)
            .map(floor => ({id: floor.id, name: lang.get(floor.name)}));
    }

    /**
     * @private
     */
    _getAllFloors(): Floor[] {
        return this._options.floors ?? this._options.visibleFloors ?? [];
    }

    /**
     * Every dungeon, by translated name.
     */
    getDungeonSelectValues(includeCurrentDungeon: boolean = true): SelectValue[] {
        return (this._options.dungeonSelectValues ?? [])
            .filter((dungeon) => includeCurrentDungeon || dungeon.id !== this._options.dungeon.id)
            .map((dungeon) => ({id: dungeon.id, name: lang.get(dungeon.name)}))
            .sort((a, b) => a.name.localeCompare(b.name));
    }
}
