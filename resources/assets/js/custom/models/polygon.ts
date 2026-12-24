import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {Attribute} from './attribute.ts';
import {Polyline} from './polyline.ts';

// L.Draw.Polygon's own type is 'polygon' already, and its constructor fills in the error message for crossing edges
L.Draw.RoutePolygon = L.Draw.Polygon.extend({
    statics: {
        TYPE: 'polygon'
    },
    // Leaflet.draw's own maxPoints option only applies to touch input
    addVertex: function (this: any, latlng: L.LatLng) {
        if (this._markers.length < c.map.polygon.maxVertices) {
            L.Draw.Polygon.prototype.addVertex.call(this, latlng);
        }
        if (this._markers.length >= c.map.polygon.maxVertices) {
            this._finishShape();
        }
    }
});

export class Polygon extends Polyline {
    /** Percentage */
    declare fill_opacity: number;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'polygon', has_route_model_binding: true, ignore_mapping_version_suffix: true});

        this.label = 'Polygon';

        this.setSynced(false);
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof Polygon, 'this is not a Polygon', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let fillOpacities: {id: number, name: string}[] = [];
        for (let i = 0; i <= 100; i += c.map.polygon.fillOpacityStep) {
            fillOpacities.push({id: i, name: `${i}%`});
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'fill_opacity',
                type: 'select',
                setter: this.setFillOpacity.bind(this),
                values: fillOpacities,
                show_default: false,
                default: c.map.polygon.defaultFillOpacity
            })
        ]);
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof Polygon, 'this is not a Polygon', this);
        super.onLayerInit();

        let options = this.layer!.options as Record<string, any>;
        // Leaflet.draw reads the rules for dragging a vertex from here
        options.poly = {
            allowIntersection: false,
            drawError: c.map.polygon.drawError
        };
        options.maxVertices = c.map.polygon.maxVertices;
    }

    /**
     * @inheritDoc
     */
    _getPolylineWeightDefault(): number {
        return c.map.polygon.defaultWeight();
    }

    /**
     * @inheritDoc
     */
    _isAnimatable(): boolean {
        return false;
    }

    /**
     * @param fillOpacity Percentage
     */
    setFillOpacity(fillOpacity: number): void {
        console.assert(this instanceof Polygon, 'this is not a Polygon', this);

        this.fill_opacity = fillOpacity;
        this.layer?.setStyle({fillOpacity: fillOpacity / 100});
    }

    toString(): string {
        return 'Polygon';
    }
}
