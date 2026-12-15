/**
 * Additions to @types/leaflet: the Leaflet internals the custom/ modules patch or extend.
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

    interface TileLayer {
        _addTile(coords: Coords, container: HTMLElement): void;
    }
}
