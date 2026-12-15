/**
 * Additions to @types/leaflet: the Leaflet internals the custom/ modules patch or extend.
 */
import 'leaflet';

declare module 'leaflet' {
    interface Layer {
        /** Set by L.Util.stamp() once the layer is added to a map or group */
        _leaflet_id?: number;
    }

    interface Tooltip {
        _content: Content | ((layer: Layer) => Content);
    }
}
