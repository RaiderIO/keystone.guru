/**
 * Additions to @types/leaflet and @types/jquery: the plugins resources/assets/js/bootstrap.js loads onto L and $
 * (leaflet-polylinedecorator, leaflet-ant-path, zikes-circlemenu), and the Leaflet internals the custom/ subclasses
 * of Leaflet classes call.
 */
import 'leaflet';

declare module 'leaflet' {
    interface PolylineDecoratorPattern {
        offset?: number | string;
        endOffset?: number | string;
        repeat?: number | string;
        symbol: PolylineDecoratorSymbol;
    }

    interface PolylineDecoratorOptions {
        patterns: PolylineDecoratorPattern[];
    }

    interface PolylineDecoratorSymbol {
        buildSymbol(dirPoint: any, latLngs: LatLng[], map: Map, index: number, total: number): Layer;
    }

    class PolylineDecorator extends FeatureGroup {
        constructor(paths: Polyline | Polyline[] | LatLngExpression[] | LatLngExpression[][], options?: PolylineDecoratorOptions);
        setPatterns(patterns: PolylineDecoratorPattern[]): void;
        setPaths(paths: Polyline | Polyline[] | LatLngExpression[] | LatLngExpression[][]): void;
    }

    function polylineDecorator(
        paths: Polyline | Polyline[] | LatLngExpression[] | LatLngExpression[][],
        options?: PolylineDecoratorOptions,
    ): PolylineDecorator;

    namespace Symbol {
        function arrowHead(options?: {
            polygon?: boolean;
            pixelSize?: number;
            headAngle?: number;
            pathOptions?: PathOptions;
        }): PolylineDecoratorSymbol;

        function dash(options?: {
            pixelSize?: number;
            pathOptions?: PathOptions;
        }): PolylineDecoratorSymbol;

        function marker(options?: {rotate?: boolean; markerOptions?: MarkerOptions}): PolylineDecoratorSymbol;
    }

    /** An animated (marching ants) polyline: a feature group around the line and its pulse. */
    class AntPath extends FeatureGroup {
        constructor(latlngs: LatLngExpression[] | LatLngExpression[][], options?: PolylineOptions & Record<string, any>);
        redraw(): this;
        getLatLngs(): LatLng[] | LatLng[][];
        setLatLngs(latlngs: LatLngExpression[] | LatLngExpression[][]): this;
        pause(): boolean;
        resume(): boolean;
        reverse(): this;
    }

    namespace polyline {
        function antPath(latlngs: LatLngExpression[] | LatLngExpression[][], options?: PolylineOptions & Record<string, any>): AntPath;
    }

    namespace DomEvent {
        function on(el: Window, types: string, fn: EventHandlerFn, context?: any): typeof DomEvent;
        function off(el: Window, types: string, fn: EventHandlerFn, context?: any): typeof DomEvent;
    }

    interface Marker {
        /** The marker's icon element while the marker is on a map. */
        _icon?: HTMLElement | null;
    }

    interface CircleMarker {
        initialize(latlng: LatLngExpression, options?: CircleMarkerOptions): void;
        _project(): void;
    }

    interface LayerGroup {
        initialize(layers?: Layer[], options?: LayerOptions): void;
    }
}

declare global {
    interface JQuery {
        circleMenu(options: Record<string, any> | string, ...args: any[]): JQuery;
    }
}
