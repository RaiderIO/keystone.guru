/**
 * Additions to @types/leaflet-draw: the draw handlers custom/models/ registers on L.Draw and their
 * tooltip strings.
 */
import 'leaflet';

declare module 'leaflet' {
    /** A class created with `L.Draw.<Feature>.extend({statics: {TYPE: ...}, ...})`. */
    interface ProjectDrawHandler {
        new (map: Map, options?: any): any;
        TYPE?: string;
        prototype: any;
        extend(props: any): any;
    }

    namespace Draw {
        let Arrow: ProjectDrawHandler;
        let AwakenedObeliskGatewayMapIcon: ProjectDrawHandler;
        let Brushline: ProjectDrawHandler;
        let DungeonFloorSwitchMarker: ProjectDrawHandler;
        let DungeonStart: ProjectDrawHandler;
        let DungeonTransport: ProjectDrawHandler;
        let DungeonTransportPath: ProjectDrawHandler;
        let Enemy: ProjectDrawHandler;
        let EnemyForcesCheckpoint: ProjectDrawHandler;
        let EnemyMultiSelect: ProjectDrawHandler;
        let EnemyPack: ProjectDrawHandler;
        let EnemyPatrol: ProjectDrawHandler;
        let FloorUnion: ProjectDrawHandler;
        let FloorUnionArea: ProjectDrawHandler;
        let KillZone: ProjectDrawHandler;
        let KillZonePath: ProjectDrawHandler;
        let MapIcon: ProjectDrawHandler;
        let MountableArea: ProjectDrawHandler;
        let Path: ProjectDrawHandler;
        let UserMousePosition: ProjectDrawHandler;
    }

    namespace Localization {
        /** Filled from lang/{locale}/leafletdraw.php. */
        interface DrawHandlers {
            arrow: {tooltip: Tooltip};
            path: {tooltip: Tooltip};
        }
    }
}
