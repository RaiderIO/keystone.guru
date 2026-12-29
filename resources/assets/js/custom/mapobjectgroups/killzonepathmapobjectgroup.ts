import {pickHexFromHandlers} from '../colorutil.ts';
import {LEAFLET_PANE_OVERLAY, LEAFLET_PANE_TOOLTIP, MAP_OBJECT_GROUP_KILLZONE_PATH, c} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {SignalEvent} from '../signalable.ts';
import type {Floor} from '../../types/mapping.d.ts';
import {ajaxRequest} from '../ajaxrequest.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

/** A point of a path segment, as the server computed it */
export interface KillZonePathPoint {
    floor_id: number;
    lat: number;
    lng: number;
}

/**
 * The way from one pull to the next, or a part of it: a transport ride is a segment of its own. The first segments start
 * at the dungeon start rather than at a pull. A bare array is a walked segment that does not say which pulls it connects.
 */
export type KillZonePathSegment = KillZonePathPoint[] | {
    points: KillZonePathPoint[],
    transport?: boolean,
    from_kill_zone_id?: number | null,
    to_kill_zone_id?: number,
};

/** The part of a path segment that is drawn as one polyline */
interface DrawableSegment {
    points: KillZonePathPoint[];
    color: string;
    transport: boolean;
    fromKillZoneId: number | null;
    toKillZoneId: number | null;
}

/** Carries the path the segment was drawn as */
interface RenderedSegment extends DrawableSegment {
    path: KillZonePath;
}

export class KillZonePathMapObjectGroup extends PolylineMapObjectGroup<KillZonePath> {
    static SIGNALS = Object.freeze({
        ...PolylineMapObjectGroup.SIGNALS,
        KILLZONEPATH_NEW: 'killzonepath:new',
    });

    declare _killZonePaths: KillZonePathSegment[];
    declare _renderedSegments: RenderedSegment[] | null;
    // Assigned by refresh()
    declare currentId: number;
    /** Like fetchAndRefresh(), but once for a burst of messages from other users */
    declare scheduleFetchAndRefresh: (routeKey: string) => void;

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_KILLZONE_PATH, editable);

        this.fa_class = 'fa-route';

        /** Server-computed path segments, set on load and updated on killzone:changed */
        this._killZonePaths = [];

        /** The {points, color, transport, path} descriptors currently drawn, or null before the first draw */
        this._renderedSegments = null;

        this.scheduleFetchAndRefresh = _.debounce(this.fetchAndRefresh.bind(this), c.map.echo.burstWaitMs, {maxWait: c.map.echo.burstMaxWaitMs});
    }

    /**
     * @protected
     */
    _getMapPane(): string {
        if (this.manager.map.options.noUI) {
            // Draw it above everything
            return LEAFLET_PANE_TOOLTIP;
        } else {
            // Draw it below everything
            return LEAFLET_PANE_OVERLAY;
        }
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): RemoteMapObject[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getPaths();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Polyline {
        let options: L.PolylineOptions = {pane: this._getMapPane()};
        if (remoteMapObject.transport) {
            options.dashArray = c.map.polyline.killzonepath.transportDashArray;
        }

        return L.polyline(this._restorePoints(remoteMapObject), options);
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): KillZonePath {
        console.assert(this instanceof KillZonePathMapObjectGroup, 'this is not a KillZonePathMapObjectGroup', this);

        return new KillZonePath(this.manager.map, layer);
    }

    /**
     * @param routeKey Public key of the dungeon route
     */
    fetchAndRefresh(routeKey: string) {
        console.assert(this instanceof KillZonePathMapObjectGroup, 'this is not a KillZonePathMapObjectGroup', this);

        ajaxRequest<{killzone_paths?: KillZonePathSegment[]}>({
            type: 'GET',
            url: `/ajax/${routeKey}/killzone/paths`,
            success: (response) => {
                this.refresh(response.killzone_paths ?? null);
            },
        });
    }

    /**
     * The paths are drawn server-side, so a change in how they are drawn means fetching them again.
     *
     * @private
     */
    _fetchAndRefreshCurrentRoute() {
        let mapContext = getState().getMapContext();

        if (mapContext instanceof MapContextDungeonRoute) {
            this.fetchAndRefresh(mapContext.getPublicKey());
        }
    }

    /**
     * @param killZonePaths Updated path segments from server
     */
    refresh(killZonePaths: KillZonePathSegment[] | null = null) {
        console.assert(this instanceof KillZonePathMapObjectGroup, 'this is not a KillZonePathMapObjectGroup', this);

        // Set the new paths if provided
        if (killZonePaths !== null) {
            this._killZonePaths = killZonePaths;
        }

        let segments = this._buildSegments();

        // Saving one pull returns the paths of the whole route, but only the segments touching that
        // pull moved; recreating the rest costs a removeLayer/addLayer pair plus a fresh set of
        // Leaflet handler registrations per polyline. A floor change or a path weight change comes
        // in without paths and does need every polyline rebuilt.
        if (killZonePaths !== null && this._renderedSegments !== null && this._renderedSegments.length === segments.length) {
            for (let i = 0; i < segments.length; i++) {
                if (this._areSegmentsEqual(this._renderedSegments[i], segments[i])) {
                    // The same line may connect other pulls now
                    this._renderedSegments[i] = {...segments[i], path: this._renderedSegments[i].path};
                    continue;
                }

                this._destroySegment(this._renderedSegments[i]);
                this._renderedSegments[i] = this._createSegment(segments[i]);
            }
            this._refreshChainedSegments();

            return;
        }

        this.clear();
        this.objects = {};
        this.currentId = 1;

        this._renderedSegments = segments.map((segment) => this._createSegment(segment));
        this._refreshChainedSegments();
    }

    /**
     * Marks the segments that connect the pulls of a chain.
     *
     * @private
     */
    _refreshChainedSegments() {
        let killZoneMapObjectGroup = this.manager.getKillZoneMapObjectGroup();
        if (!killZoneMapObjectGroup) {
            return;
        }

        for (let segment of this._renderedSegments ?? []) {
            let from = segment.fromKillZoneId === null ? null : killZoneMapObjectGroup.findMapObjectById(segment.fromKillZoneId);
            let to = segment.toKillZoneId === null ? null : killZoneMapObjectGroup.findMapObjectById(segment.toKillZoneId);

            segment.path.setChained(from !== null && to !== null && killZoneMapObjectGroup.chainedPulls.isConnected(from, to));
        }
    }

    /**
     * Builds the descriptor of every path segment that is drawable on the current floor.
     *
     * @private
     */
    _buildSegments(): DrawableSegment[] {
        let currentFloorId = (getState().getCurrentFloor() as Floor).id;
        let totalSegments = this._killZonePaths.length;
        let segments = [];

        for (let i = 0; i < totalSegments; i++) {
            let segment = this._killZonePaths[i];
            let transport = !Array.isArray(segment) && segment.transport === true;
            let points = Array.isArray(segment) ? segment : segment.points;
            let fromKillZoneId = Array.isArray(segment) ? null : (segment.from_kill_zone_id ?? null);
            let toKillZoneId = Array.isArray(segment) ? null : (segment.to_kill_zone_id ?? null);
            let progress = totalSegments <= 1 ? 100 : (i / (totalSegments - 1)) * 100;
            let color = pickHexFromHandlers(c.map.killZonePath.defaultHandlers, progress);

            // Because pathfinding always transitions through floor-switch markers, consecutive
            // same-floor points of a walked segment are always contiguous in the segment array.
            // A transport's mapped path may leave the floor and come back, so it is drawn per run.
            let floorRuns = transport ? this._getFloorRuns(points, currentFloorId) :
                [points.filter(p => p.floor_id === currentFloorId)];

            for (let floorPoints of floorRuns) {
                if (floorPoints.length < 2) {
                    continue;
                }

                segments.push({
                    points: floorPoints,
                    color: color,
                    transport: transport,
                    fromKillZoneId: fromKillZoneId,
                    toKillZoneId: toKillZoneId,
                });
            }
        }

        return segments;
    }

    /**
     * @returns Each run of consecutive points on the floor, in order.
     * @private
     */
    _getFloorRuns(points: KillZonePathPoint[], floorId: number): KillZonePathPoint[][] {
        let runs = [];
        let run = [];

        for (let point of points) {
            if (point.floor_id === floorId) {
                run.push(point);
            } else if (run.length > 0) {
                runs.push(run);
                run = [];
            }
        }
        runs.push(run);

        return runs;
    }

    /**
     * @returns The segment descriptor, carrying the path it was drawn as
     * @private
     */
    _createSegment(segment: DrawableSegment): RenderedSegment {
        let options: {polyline: {color: string}, transport?: boolean} = {polyline: {color: segment.color}};
        if (segment.transport) {
            options.transport = true;
        }

        let path = this.createNewPath(segment.points, options);
        this.setMapObjectVisibility(path, true);

        return {...segment, path: path};
    }

    /**
     * @private
     */
    _destroySegment(renderedSegment: RenderedSegment) {
        this.setLayerToMapObject(null, renderedSegment.path);
        renderedSegment.path.cleanup();
        // Removes it from this.objects through the group's own object:deleted handler.
        renderedSegment.path.localDelete();
    }

    /**
     * @private
     */
    _areSegmentsEqual(a: DrawableSegment, b: DrawableSegment): boolean {
        if (a.color !== b.color || a.transport !== b.transport || a.points.length !== b.points.length) {
            return false;
        }

        for (let i = 0; i < a.points.length; i++) {
            if (a.points[i].floor_id !== b.points[i].floor_id ||
                a.points[i].lat !== b.points[i].lat ||
                a.points[i].lng !== b.points[i].lng) {
                return false;
            }
        }

        return true;
    }

    load() {
        console.assert(this instanceof KillZonePathMapObjectGroup, 'this is not a KillZonePathMapObjectGroup', this);

        this._killZonePaths = (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getKillZonePaths();

        let killZoneMapObjectGroup = this.manager.getKillZoneMapObjectGroup()!;
        // let killZoneChangedFn = (event) => this.refresh(event.data.object.killzone_paths !== undefined ? event.data.object.killzone_paths : null)

        let self = this;
        let killZoneChangedFn = function (event: SignalEvent) {
            self.refresh(event.data.object.killzone_paths !== undefined ? event.data.object.killzone_paths : null)
        };

        // Deleting killzones retrieves the raw json, handle it slightly differently
        let killZoneDeletedFn = function (event: SignalEvent) {
            self.refresh(event.data.json.killzone_paths !== undefined ? event.data.json.killzone_paths : null);
        }

        // Every route preview on the search page loads this group again
        killZoneMapObjectGroup.unregister([MapObjectGroup.SIGNALS.SAVE_SUCCESS, MapObjectGroup.SIGNALS.DELETE_SUCCESS, KillZoneMapObjectGroup.SIGNALS.CHAINEDPULLS_CHANGED], this);
        getState().unregister([StateManager.SIGNALS.KILLZONEPATHWEIGHT_CHANGED, StateManager.SIGNALS.KILLZONEPATHWALKED_CHANGED], this);

        killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.SAVE_SUCCESS, this, killZoneChangedFn);
        killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.DELETE_SUCCESS, this, killZoneDeletedFn);
        killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.CHAINEDPULLS_CHANGED, this, () => this._refreshChainedSegments());

        getState().register(StateManager.SIGNALS.KILLZONEPATHWEIGHT_CHANGED, this, () => this.refresh());
        getState().register(StateManager.SIGNALS.KILLZONEPATHWALKED_CHANGED, this, () => this._fetchAndRefreshCurrentRoute());

        this.refresh();
        this._initialized = true;
    }

    update() {
        super.update();

        this.refresh();
    }

    /**
     * Creates a new Path based on some vertices and save it to the server.
     */
    createNewPath(vertices: KillZonePathPoint[], options: Record<string, any>): KillZonePath {
        console.assert(this instanceof KillZonePathMapObjectGroup, 'this is not a KillZonePathMapObjectGroup', this);

        let weight = getState().getKillZonePathWeight();
        // Thicken the pull-connection lines by the multiplier passed from PHP (e.g. small thumbnail renders)
        // so the miniature still reads as a route shape. Null/absent keeps the normal width.
        let killZonePathWeightMultiplier = this.manager.map.options.killZonePathWeightMultiplier;
        if (killZonePathWeightMultiplier) {
            weight *= killZonePathWeightMultiplier;
        }

        let path = this.loadMapObject($.extend(true, {}, {
            id: this.currentId++,
            polyline: {
                color: c.map.polyline.killzonepath.color,
                color_animated: null,
                weight: weight,
                vertices_json: JSON.stringify(vertices),
            }
        }, options));

        this.signal(KillZonePathMapObjectGroup.SIGNALS.KILLZONEPATH_NEW, {newPath: path});
        return path;
    }
}
