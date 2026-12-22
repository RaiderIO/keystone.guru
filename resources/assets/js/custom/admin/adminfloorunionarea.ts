import {Attribute} from '../models/attribute.ts';
import {VersionableMapObject} from '../models/versionablemapobject.ts';
import type {DungeonMap} from '../dungeonmap.js';
import type {Floor, Vertex} from '../../types/mapping.d.ts';

// $(function () {
L.Draw.FloorUnionArea = L.Draw.Polygon.extend({
    statics: {
        TYPE: 'floorunionarea'
    },
    options: {},
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.FloorUnionArea.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// });

export class FloorUnionArea extends VersionableMapObject {
    declare color: string | null;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'floorunionarea', has_route_model_binding: true});

        this.color = null;
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof FloorUnionArea, 'this was not an FloorUnionArea', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).filter((attribute) => {
            return !['faction', 'teeming'].includes(attribute.options.name);
        }).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: (getState().getCurrentFloor() as Floor).id
            }),
            new Attribute({
                name: 'floor_union_id',
                type: 'int',
                edit: true
            }),
            new Attribute({
                name: 'vertices_json',
                type: 'string',
                edit: false,
                getter: function () {
                    return JSON.stringify(self.getVertices());
                }
            })
        ]);
    }

    isEditableByPopup(): boolean {
        return getState().isMapAdmin();
    }

    getVertices(): Vertex[] {
        console.assert(this instanceof FloorUnionArea, 'this is not an FloorUnionArea', this);

        let coordinates = (this.layer as L.Polygon).toGeoJSON().geometry.coordinates[0] as [number, number][];
        let result: Vertex[] = [];
        for (let i = 0; i < coordinates.length - 1; i++) {
            result.push({lat: coordinates[i][1], lng: coordinates[i][0]});
        }
        return result;
    }

    toString(): string {
        console.assert(this instanceof FloorUnionArea, 'this is not an FloorUnionArea', this);

        return 'Floor Union Area-' + this.id;
    }

    cleanup(): void {
        console.assert(this instanceof FloorUnionArea, 'this is not an FloorUnionArea', this);

        super.cleanup();
    }
}
