import type {DungeonMap} from '../dungeonmap.ts';
import {Attribute} from './attribute.ts';
import {MapObject, type MapObjectOptions} from './mapobject.ts';

export class VersionableMapObject extends MapObject {
    declare mapping_version_id: number | null;

    constructor(map: DungeonMap, layer: L.Layer | null, options: MapObjectOptions) {
        let existingRouteSuffix = typeof options.route_suffix !== 'undefined' ? options.route_suffix : options.name;
        let mappingVersionId = getState().getMapContext().getMappingVersion().id;

        let routeSuffix = typeof options.ignore_mapping_version_suffix !== 'undefined' && options.ignore_mapping_version_suffix ?
            existingRouteSuffix : `mappingVersion/${mappingVersionId}/${existingRouteSuffix}`

        super(map, layer, $.extend({}, options, {route_suffix: routeSuffix}));

        this.mapping_version_id = mappingVersionId;
    }


    _getAttributes(force: boolean = false): Attribute[] {
        return super._getAttributes(force).concat([
            new Attribute({
                name: 'mapping_version_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: null
            }),
        ]);
    }
}
