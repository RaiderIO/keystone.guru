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
        let MapText: ProjectDrawHandler;
        let MountableArea: ProjectDrawHandler;
        let RoutePolygon: ProjectDrawHandler;
        let Path: ProjectDrawHandler;
        let UserMousePosition: ProjectDrawHandler;
    }

    /** Leaflet.draw internals that custom/mapcontrols/drawcontrols.ts patches or calls. */
    interface Toolbar {
        options: any;
        _modes: Record<string, {handler: Handler; button: HTMLElement}>;

        disable(): void;
    }

    namespace Control {
        interface Draw {
            _toolbars: {draw: Toolbar};
        }
    }

    interface EditToolbar {
        _checkDisabled(): void;

        _save(): void;

        _clearAllLayers(): void;
    }

    namespace Draw {
        interface Feature {
            type: string;

            completeShape?(): void;

            deleteLastVertex?(): void;
        }
    }

    namespace Edit {
        interface PolyVerticesEdit {
            _poly: Polyline & {options: PolylineOptions & {allowVertexCreationDuringEdit?: boolean, maxVertices?: number}};
            _markers: Marker[];

            _createMiddleMarker(marker1: Marker, marker2: Marker): void;

            _fireEdit(): void;

            _onMarkerClick(e: LeafletMouseEvent): void;

            updateMarkers(): void;
        }
    }

    namespace Localization {
        /** Filled from lang/{locale}/leafletdraw.php. */
        interface DrawHandlers {
            arrow: {tooltip: Tooltip};
            path: {tooltip: Tooltip};
        }
    }
}
