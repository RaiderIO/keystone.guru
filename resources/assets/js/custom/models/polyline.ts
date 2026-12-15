import {c, type polylineDefaultColor} from '../constants.js';
import {DungeonMap} from '../dungeonmap.js';
import {PolylineVisual} from '../polylinevisuals/polylinevisual.js';
import {Attribute} from './attribute.ts';
import {MapObject, type MapObjectOptions} from './mapobject.ts';
import type {Floor, Vertex} from '../../types/mapping.d.ts';
import {VersionableMapObject} from './versionablemapobject.ts';

/** Weights come from a cookie as a string, or from the server and the weight select as a number */
type PolylineWeight = number | string;

export interface PolylineProperties {
    color: string;
    color_animated: string | null;
    weight: PolylineWeight;
}

export class Polyline extends VersionableMapObject {
    declare weight: PolylineWeight;
    declare visual: PolylineVisual;
    declare polyline: PolylineProperties;
    declare layer: L.Polyline | null;

    constructor(map: DungeonMap, layer: L.Polyline | null, options: MapObjectOptions) {
        super(map, layer, options);
        let self = this;

        this.weight = c.map.polyline.defaultWeight;

        this.visual = this._createVisual(map);

        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, this._onMapStateChanged.bind(this));
        this.register([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this, function (shownHiddenEvent: {data: {visible: boolean}}) {
            self.visual.setAnimatedLayerVisibility(shownHiddenEvent.data.visible);
        });
    }

    /**
     * Called when the map state changes. Subclasses extend this rather than registering for the signal again.
     */
    _onMapStateChanged(mapStateChangedEvent: {data: {previousMapState: unknown, newMapState: unknown}}): void {
        // Don't interfere with refreshing map states; that's what the map:beforerefresh event is for
        if (mapStateChangedEvent.data.previousMapState instanceof EditMapState ||
            mapStateChangedEvent.data.previousMapState instanceof DeleteMapState) {
            // Show it again when the edit/delete map state was restored
            this.visual.setAnimatedLayerVisibility(this.shouldBeVisible());
        }
        // Don't do else; we may transition from edit to delete map state
        if (mapStateChangedEvent.data.newMapState instanceof EditMapState ||
            mapStateChangedEvent.data.newMapState instanceof DeleteMapState) {
            // Hide it when we're going to edit. It will be visible again when we've synced the polyline
            this.visual.setAnimatedLayerVisibility(false);
        }
    }

    /**
     * @inheritDoc
     */
    _onMapBeforeRefresh(mapBeforeRefreshEvent: unknown): void {
        super._onMapBeforeRefresh(mapBeforeRefreshEvent);

        // Hide yo wife, hide yo children (and animated layers)
        this.visual.setAnimatedLayerVisibility(false);
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        let weights: {id: number, name: number}[] = [];
        for (let i = c.map.polyline.minWeight; i <= c.map.polyline.maxWeight; i++) {
            weights.push({
                id: i,
                name: i
            });
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: (getState().getCurrentFloor() as Floor).id,
            }),
            new Attribute({
                name: 'polyline',
                type: 'object',
                default: null,
                setter: this.setPolyline.bind(this),
                attributes: [
                    new Attribute({
                        name: 'color',
                        type: 'color',
                        edit: this._isColorEditable(),
                        setter: this.setPolylineColor.bind(this),
                        default: this._getPolylineColorDefault.bind(this)
                    }),
                    new Attribute({
                        name: 'color_animated',
                        type: 'color',
                        edit: this._isAnimatable() && getState().hasPatreonBenefit(c.patreonbenefits.animated_polylines),
                        setter: this.setPolylineColorAnimated.bind(this),
                        // This default sets enemy patrols to animate by default - do not want?
                        default: function () {
                            let result: string | null = null;

                            if (self.id === null && self._isAnimatable() && getState().hasPatreonBenefit(c.patreonbenefits.animated_polylines)) {
                                result = c.map.polyline.defaultColorAnimated;
                            }

                            return result;
                        }
                    }),
                    new Attribute({
                        name: 'weight',
                        type: 'select',
                        edit: this._isWeightEditable(),
                        setter: this.setPolylineWeight.bind(this),
                        values: weights,
                        show_default: false,
                        default: this._getPolylineWeightDefault.bind(this)
                    }),
                    new Attribute({
                        name: 'vertices_json',
                        type: 'string',
                        edit: false,
                        getter: function () {
                            return JSON.stringify(self.getVertices());
                        }
                    })
                ]
            }),
        ]);
    }

    _getPolylineColorDefault(): string | typeof polylineDefaultColor {
        return c.map.polyline.defaultColor;
    }

    _getPolylineWeightDefault(): PolylineWeight {
        return c.map.polyline.defaultWeight;
    }

    /**
     * Whether the user picks the colour of this polyline.
     */
    _isColorEditable(): boolean {
        return true;
    }

    /**
     * Whether the user picks the weight of this polyline. When not, the weight is stored but the layer keeps its own style.
     */
    _isWeightEditable(): boolean {
        return true;
    }

    /**
     * Whether this polyline can be given an animated layer.
     */
    _isAnimatable(): boolean {
        return true;
    }

    setPolyline(polyline: PolylineProperties): void {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);
        this.polyline = polyline;
    }

    /**
     * @inheritDoc
     */
    localDelete(massDelete: boolean = false): void {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        this.visual.removeAnimatedLayer();

        super.localDelete(massDelete);
    }

    /**
     * @inheritDoc
     */
    isEditable(): boolean {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        return !this.isLocal();
    }

    /**
     * Sets the color for the polyline.
     */
    setPolylineColor(color: string): void {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        this.polyline.color = color;
        this.visual.setColor(this.polyline.color);
    }

    /**
     * Sets the animated color for this polyline.
     */
    setPolylineColorAnimated(color: string | null): void {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        this.polyline.color_animated = color;

        this.visual.setAnimated(this.polyline.color_animated !== null && this._isAnimatable() ? {
            color: this.polyline.color,
            colorAnimated: this.polyline.color_animated,
            weight: this.polyline.weight as number
        } : null);
    }

    /**
     * Sets the weight for the polyline
     */
    setPolylineWeight(weight: PolylineWeight): void {
        console.assert(this instanceof Polyline, 'this was not a Polyline', this);

        this.polyline.weight = weight;

        if (!this._isWeightEditable()) {
            return;
        }

        this.visual.setWeight(this.polyline.weight as number);
    }

    /**
     * Gets the vertices of this polyline.
     */
    getVertices(): Vertex[] {
        console.assert(this instanceof Polyline, 'this is not a Polyline', this);

        let geometry = this.layer!.toGeoJSON().geometry as GeoJSON.LineString | GeoJSON.Polygon;
        // A polygon is a list of rings; its outer ring repeats the first vertex at the end to close it
        let coordinates = geometry.type === 'Polygon' ? geometry.coordinates[0].slice(0, -1) : geometry.coordinates;
        let result: Vertex[] = [];
        for (let i = 0; i < coordinates.length; i++) {
            // 0 is lng, 1 is lat
            result.push({lat: coordinates[i][1], lng: coordinates[i][0]});
        }
        return result;
    }

    getVisualLayer(): L.Path {
        return this.layer as L.Polyline;
    }

    getVisualVertices(): Vertex[] {
        return this.getVertices();
    }

    bindVisualPopup(layer: L.Layer): void {
        this._assignPopup(layer);
    }

    _createVisual(map: DungeonMap): PolylineVisual {
        // tsc reads PolylineVisualOwner's JSDoc typedef as a single property named '', which nothing satisfies
        return new PolylineVisual(map, this as unknown as ConstructorParameters<typeof PolylineVisual>[1]);
    }

    /**
     * @inheritDoc
     */
    _getDecorator(): L.Layer | null {
        return this.visual.createDecorator(this.polyline.color);
    }

    cleanup(): void {
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this);
        this.unregister([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this);

        super.cleanup();
        // Remove the animated layer if there was any
        this.visual.setAnimatedLayerVisibility(false);
    }
}
