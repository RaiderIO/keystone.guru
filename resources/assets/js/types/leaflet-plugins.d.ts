/**
 * Additions to @types/leaflet for the controls the map controls register on L.Control at runtime.
 */
import 'leaflet';

declare module 'leaflet' {
    namespace Control {
        /** The DOM element control of whichever map control was added last. */
        let domElement: new (options?: MapControlFactoryOptions) => Control;
    }

    /** Also takes the custom corners DungeonMap adds, such as 'bottomhorizontalcenter'. */
    export interface MapControlFactoryOptions {
        position?: string;
    }

    namespace control {
        let domElement: (options?: MapControlFactoryOptions) => Control;
    }
}
