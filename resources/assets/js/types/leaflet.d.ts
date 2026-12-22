/**
 * Additions to @types/leaflet: the Leaflet internals the custom/ modules patch, extend or call.
 */
import 'leaflet';

declare module 'leaflet' {
    namespace Map {
        class Keyboard extends Handler {
            keyCodes: {
                left: number[];
                right: number[];
                down: number[];
                up: number[];
                zoomIn: number[];
                zoomOut: number[];
            };
        }
    }

    interface Map {
        /** The control corners by position, such as 'topleft'; DungeonMap adds its own */
        _controlCorners: Record<string, HTMLElement>;
        _controlContainer: HTMLElement;
        /** Leaflet 1.9 has no such handler: it only has tapHold */
        tap?: Handler;
    }

    interface TileLayer {
        _addTile(coords: Coords, container: HTMLElement): void;
    }

    interface Layer {
        /** Set by L.Util.stamp() once the layer is added to a map or group */
        _leaflet_id?: number;
    }

    interface Tooltip {
        _content: Content | ((layer: Layer) => Content);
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

    interface Polyline {
        _projectLatlngs(latlngs: LatLng[] | LatLng[][], result: Point[][], projectedBounds: Bounds): void;
    }

    interface LayerGroup {
        initialize(layers?: Layer[], options?: LayerOptions): void;
    }
}
