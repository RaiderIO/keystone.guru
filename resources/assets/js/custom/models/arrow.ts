import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {PolylineVisual} from '../polylinevisuals/polylinevisual.ts';
import {Polyline} from './polyline.ts';

L.Draw.Arrow = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'arrow'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        options.showLength = false;
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.Arrow.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    },
    // Auto-finish after exactly 2 points (start and tip)
    addVertex: function (this: any, latlng: L.LatLng) {
        L.Draw.Polyline.prototype.addVertex.call(this, latlng);
        if (this._markers.length === 2) {
            this._finishShape();
        }
    }
});

// Copy pasted from path.js pattern
L.Draw.Arrow.prototype._getTooltipText = function () {
    var labelText;
    if (this._markers.length === 0) {
        labelText = {
            text: L.drawLocal.draw.handlers.arrow.tooltip.start
        };
    } else {
        labelText = {
            text: L.drawLocal.draw.handlers.arrow.tooltip.cont
        };
    }
    return labelText;
};

export class Arrow extends Polyline {
    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'arrow', has_route_model_binding: true, ignore_mapping_version_suffix: true});

        this.label = 'Arrow';
        this.decorator = null;

        this.setSynced(false);
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof Arrow, 'this is not an Arrow', this);
        super.onLayerInit();

        // An arrow is always exactly two vertices, so it opts out of the middle markers that
        // Leaflet.draw uses to insert new ones. MapObjectGroup#setLayerToMapObject() hands the map
        // object a brand new layer on every rebuild (floor switch, live session update), so this
        // must be (re)applied per layer rather than once in the constructor (#3966).
        (this.layer!.options as Record<string, any>).allowVertexCreationDuringEdit = false;
    }

    /**
     * @inheritDoc
     */
    _getPolylineColorDefault(): string | (() => string) {
        return c.map.arrow.defaultColor;
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): PolylineVisual {
        return new PolylineVisual(map, this, {
            decorator: {offset: '100%', repeat: 0, pixelSize: 15}
        });
    }

    toString(): string {
        return 'Arrow';
    }
}
