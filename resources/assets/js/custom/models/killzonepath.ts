import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {getChainedBorderOptions} from '../killzonevisuals/chainedborder.ts';
import {Polyline} from './polyline.ts';

L.Draw.KillZonePath = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'killzonepath'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        options.showLength = false;
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.KillZonePath.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// Copy pasted from https://github.com/Leaflet/Leaflet.draw/blob/develop/src/draw/handler/Draw.Polyline.js#L470
// Adjusted so that it uses the correct drawing strings
L.Draw.KillZonePath.prototype._getTooltipText = function () {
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

export class KillZonePath extends Polyline {
    declare _chainedBorderLayer: L.Polyline | null;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'killzonepath'});

        this.label = 'KillZonePath';
        this.decorator = null;
        this._chainedBorderLayer = null;

        this.setSynced(false);
    }

    /**
     * Sets whether this path connects two pulls of a chain, which puts a border along it.
     */
    setChained(isChained: boolean): void {
        if (isChained === (this._chainedBorderLayer !== null)) {
            return;
        }

        let layer = this.layer!;
        if (this._chainedBorderLayer !== null) {
            layer.off('add remove', this._syncChainedBorder, this);
            this._chainedBorderLayer.remove();
            this._chainedBorderLayer = null;
            return;
        }

        this._chainedBorderLayer = L.polyline(
            layer.getLatLngs() as L.LatLng[],
            getChainedBorderOptions(this.map, layer.options.weight!),
        );
        // The path comes and goes with the floor and the visibility of its group
        layer.on('add remove', this._syncChainedBorder, this);
        this._syncChainedBorder();
    }

    /**
     * @private
     */
    _syncChainedBorder(): void {
        let leafletMap = this.map.leafletMap;
        if (leafletMap.hasLayer(this.layer!)) {
            this._chainedBorderLayer!.addTo(leafletMap);
        } else {
            this._chainedBorderLayer!.remove();
        }
    }

    _getPolylineColorDefault(): string {
        return c.map.polyline.killzonepath.color;
    }

    // /**
    //  * Rebuild the decorators for this route (directional arrows etc).
    //  * @private
    //  */
    // _getDecorator() {
    //     console.assert(this instanceof KillZonePath, 'this is not a KillZonePath', this);
    //     return L.polylineDecorator(this.layer, {
    //         patterns: [
    //             {
    //                 offset: 25,
    //                 repeat: 50,
    //                 symbol: L.Symbol.arrowHead({
    //                     pixelSize: 24,
    //                     pathOptions: {fillOpacity: 1, weight: 0, color: this.polyline.color}
    //                 })
    //             }
    //         ]
    //     });
    // }

    isEditable(): boolean {
        return false;
    }

    toString(): string {
        return 'KillZonePath';
    }
}
