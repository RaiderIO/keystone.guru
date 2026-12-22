import type {AntPath, PolylineDecorator} from 'leaflet';
import {c} from '../constants.ts';

/** What a {@see PolylineVisual} asks of the polyline it draws. */
export interface PolylineVisualOwner {
    /**
     * The layer of the polyline, restyled in place and followed by the decorator
     */
    getVisualLayer: () => L.Polyline;
    /** The points the animated layer follows */
    getVisualVertices: () => {lat: number, lng: number}[];
    /** Gives a layer the visual draws the popup of the polyline */
    bindVisualPopup: (layer: L.Layer) => void;
}

export interface PolylineVisualDecorator {
    /** Where along the line the first arrow head sits */
    offset: number | string;
    /** Distance between arrow heads, 0 for a single one */
    repeat: number;
    /** Size of an arrow head */
    pixelSize: number;
}

export interface PolylineVisualOptions {
    /** The arrow heads drawn along the line, if any */
    decorator?: PolylineVisualDecorator | null;
}

/**
 * Draws a polyline: the colour and weight of its layer, its animated (ant path) variant, and the arrow heads along
 * it.
 */
export class PolylineVisual {
    declare map: DungeonMap;
    declare owner: PolylineVisualOwner;
    declare layerAnimated: AntPath | null;
    declare _decorator: PolylineVisualDecorator | null;

    constructor(map: DungeonMap, owner: PolylineVisualOwner, options: PolylineVisualOptions = {}) {
        this.map = map;
        this.owner = owner;
        /** Separate layer which represents the animated state of the line, if any */
        this.layerAnimated = null;
        this._decorator = options.decorator ?? null;
    }

    setColor(color: string) {
        let layer = this.owner.getVisualLayer();
        layer.setStyle({
            fillColor: color,
            color: color
        });
        layer.redraw();
    }

    setWeight(weight: number) {
        let layer = this.owner.getVisualLayer();
        layer.setStyle({
            weight: weight
        });
        layer.redraw();

        if (this.layerAnimated !== null) {
            this.layerAnimated.setStyle({
                weight: weight
            });
            this.layerAnimated.redraw();
        }
    }

    /**
     * Throws away the animated layer and, when given a style, draws and shows a new one along the vertices.
     */
    setAnimated(style: {color: string, colorAnimated: string, weight: number} | null) {
        this.removeAnimatedLayer();

        if (style === null) {
            return;
        }

        this.layerAnimated = L.polyline.antPath(this.owner.getVisualVertices(),
            $.extend({}, c.map.polyline.polylineOptionsAnimated, {
                color: style.color,
                pulseColor: style.colorAnimated,
                weight: style.weight
            })
        );
        this.owner.bindVisualPopup(this.layerAnimated);
        this.setAnimatedLayerVisibility(true);
    }

    /**
     * Hides the animated layer, if any, and forgets it.
     */
    removeAnimatedLayer() {
        this.setAnimatedLayerVisibility(false);
        this.layerAnimated = null;
    }

    /**
     * Sets the animated layer to be visible or not.
     */
    setAnimatedLayerVisibility(visible: boolean) {
        if (this.layerAnimated === null) {
            return;
        }

        if (visible) {
            if (!this.map.drawnLayers!.hasLayer(this.layerAnimated)) {
                this.map.drawnLayers!.addLayer(this.layerAnimated);
            }
        } else {
            if (this.map.drawnLayers!.hasLayer(this.layerAnimated)) {
                this.map.drawnLayers!.removeLayer(this.layerAnimated);
            }
        }
    }

    /**
     * @param color Colour of the arrow heads
     * @returns The arrow heads along the layer, or null when the line has none
     */
    createDecorator(color: string): PolylineDecorator | null {
        if (this._decorator === null) {
            return null;
        }

        return L.polylineDecorator(this.owner.getVisualLayer(), {
            patterns: [
                {
                    offset: this._decorator.offset,
                    repeat: this._decorator.repeat,
                    symbol: L.Symbol.arrowHead({
                        pixelSize: this._decorator.pixelSize,
                        pathOptions: {fillOpacity: 1, weight: 0, color: color}
                    })
                }
            ]
        });
    }
}
