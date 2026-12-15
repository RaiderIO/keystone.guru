/**
 * Additions to @types/leaflet for the untyped Leaflet plugins (leaflet-pather, leaflet.heat,
 * leaflet-polylinedecorator), the Leaflet internals the custom/ modules extend, and the controls the
 * map controls register on L.Control at runtime.
 */
import 'leaflet';

declare module 'leaflet' {
    interface Polyline {
        _projectLatlngs(latlngs: LatLng[] | LatLng[][], result: Point[][], projectedBounds: Bounds): void;
    }

    namespace Control {
        /** The status bar of whichever map control was added last. */
        let Statusbar: new (options?: MapControlFactoryOptions) => Control;
        /** The DOM element control of whichever map control was added last. */
        let domElement: new (options?: MapControlFactoryOptions) => Control;
    }

    /** Also takes the custom corners DungeonMap adds, such as 'bottomhorizontalcenter'. */
    export interface MapControlFactoryOptions {
        position?: string;
    }

    namespace control {
        let statusbar: (options?: MapControlFactoryOptions) => Control;
        let domElement: (options?: MapControlFactoryOptions) => Control;
    }

    export interface PatherOptions {
        strokeWidth?: number;
        smoothFactor?: number;
        pathColour?: string;
        mode?: number;
    }

    export interface PatherCreatedEvent extends LeafletEvent {
        latLngs: LatLng[];
        polyline: any;
    }

    class Pather extends FeatureGroup {
        static MODE: {VIEW: number; CREATE: number; EDIT: number; DELETE: number; APPEND: number; EDIT_APPEND: number; ALL: number};

        constructor(options?: PatherOptions);

        setMode(mode: number): void;

        setOptions(options: PatherOptions): void;

        removePath(polyline: any): void;
    }

    export interface HeatLayer extends Layer {
        _canvas?: HTMLCanvasElement | null;
        _redraw?: (this: any) => void;

        setLatLngs(latLngs: any[]): this;

        addLatLng(latLng: any): this;

        setOptions(options: object): this;

        redraw(): this;
    }

    function heatLayer(latLngs: any[], options?: object): HeatLayer;

    export interface PolylineDecoratorPattern {
        offset?: number | string;
        endOffset?: number | string;
        repeat?: number | string;
        symbol: any;
    }

    function polylineDecorator(paths: Polyline | Polyline[] | LatLngExpression[], options?: {patterns: PolylineDecoratorPattern[]}): FeatureGroup;

    namespace Symbol {
        function arrowHead(options?: {pixelSize?: number; polygon?: boolean; headAngle?: number; pathOptions?: PathOptions}): any;

        function dash(options?: {pixelSize?: number; pathOptions?: PathOptions}): any;

        function marker(options?: {rotate?: boolean; markerOptions?: MarkerOptions}): any;
    }
}
