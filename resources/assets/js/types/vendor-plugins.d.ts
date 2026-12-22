/**
 * Additions to @types/leaflet and @types/jquery: the plugins resources/assets/js/bootstrap.ts loads onto L and $
 * (leaflet-polylinedecorator, leaflet-ant-path, zikes-circlemenu).
 */
import 'leaflet';
import 'datatables.net';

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
}

declare global {
    interface JQuery {
        circleMenu(options: Record<string, any> | string, ...args: any[]): JQuery;
    }
}
