import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {PolylineVisual} from '../polylinevisuals/polylinevisual.ts';
import {Attribute} from './attribute.ts';
import {Polyline} from './polyline.ts';

L.Draw.Path = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'path'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        options.showLength = false;
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.Path.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// Copy pasted from https://github.com/Leaflet/Leaflet.draw/blob/develop/src/draw/handler/Draw.Polyline.js#L470
// Adjusted so that it uses the correct drawing strings
L.Draw.Path.prototype._getTooltipText = function () {
    var showLength = this.options.showLength,
        labelText, distanceStr;
    if (this._markers.length === 0) {
        labelText = {
            text: L.drawLocal.draw.handlers.path.tooltip.start
        };
    } else {
        distanceStr = showLength ? this._getMeasurementString() : '';

        if (this._markers.length === 1) {
            labelText = {
                text: L.drawLocal.draw.handlers.path.tooltip.cont,
                subtext: distanceStr
            };
        } else {
            labelText = {
                text: L.drawLocal.draw.handlers.path.tooltip.end,
                subtext: distanceStr
            };
        }
    }
    return labelText;
}

export class Path extends Polyline {
    declare linked_awakened_obelisk_id: number | null;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'path', has_route_model_binding: true, ignore_mapping_version_suffix: true});

        this.label = 'Path';
        this.decorator = null;

        this.setSynced(false);
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof Path, 'this is not a Path', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'linked_awakened_obelisk_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: null
            }),
        ]);
    }

    _getPolylineColorDefault(): string | (() => string) {
        return c.map.path.defaultColor;
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): PolylineVisual {
        return new PolylineVisual(map, this, {
            decorator: {offset: 25, repeat: 100, pixelSize: 12}
        });
    }

    /**
     * @inheritDoc
     */
    isEditable(): boolean {
        return this.linked_awakened_obelisk_id === null;
    }

    /**
     * @inheritDoc
     */
    isDeletable(): boolean {
        return this.linked_awakened_obelisk_id === null;
    }

    toString(): string {
        return 'Path';
    }
}
