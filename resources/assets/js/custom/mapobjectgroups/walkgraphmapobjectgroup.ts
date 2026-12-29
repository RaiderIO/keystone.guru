import {LEAFLET_PANE_OVERLAY, MAP_OBJECT_GROUP_WALK_GRAPH, WALK_GRAPH_LAYER_STYLE_AREA, c} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {Floor} from '../../types/mapping.d.ts';
import {ajaxRequest} from '../ajaxrequest.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export interface WalkGraphFloorResponse {
    run_count: number;
    min_runs: number;
    max_run_count: number;
    /** [runCount, fromLat, fromLng, toLat, toLng] */
    segments: number[][];
}

export interface WalkGraphFloorAreaResponse {
    run_count: number;
    min_runs: number;
    /** Closed rings of [lat, lng]; a ring winding against the one around it is a hole in it */
    rings: L.LatLngTuple[][];
}

/**
 * Draws where players walked on the current floor, built from combat logs. Holds no map objects: the floor's walk graph
 * is fetched the first time the group is shown on that floor, and drawn on a single canvas in one of two styles:
 * every walked segment as one polyline per shading band, or the outline of the walkable area as one polygon.
 */
export class WalkGraphMapObjectGroup extends MapObjectGroup {
    declare _style: string;
    declare _responsesByFloorId: Record<number, WalkGraphFloorResponse | WalkGraphFloorAreaResponse>;
    declare _requestedFloorIds: Record<number, boolean>;
    declare _drawnLayerGroup: L.LayerGroup | null;
    declare _drawnFloorId: number | null;
    declare _canvasRenderer: L.Canvas | null;

    /**
     * @param style WALK_GRAPH_LAYER_STYLE_SEGMENTS or WALK_GRAPH_LAYER_STYLE_AREA
     */
    constructor(manager: MapObjectGroupManager, style: string) {
        super(manager, MAP_OBJECT_GROUP_WALK_GRAPH, false);

        this.fa_class = 'fa-shoe-prints';

        this._style = style;

        this._responsesByFloorId = {};

        this._requestedFloorIds = {};

        /** The layer group the current floor was last drawn into */
        this._drawnLayerGroup = null;

        this._drawnFloorId = null;

        this._canvasRenderer = null;
    }

    /**
     * @inheritDoc
     */
    _getMapPane() {
        return LEAFLET_PANE_OVERLAY;
    }

    /**
     * @inheritDoc
     */
    _getRawObjects(): RemoteMapObject[] {
        return [];
    }

    /**
     * @inheritDoc
     */
    isCanvasRendered() {
        return true;
    }

    /**
     * @inheritDoc
     */
    setVisibility(visible: boolean) {
        super.setVisibility(visible);

        // Also called from the base constructor, when this group's own fields are still unset
        if (visible && this._initialized) {
            this._showCurrentFloor();
        }
    }

    /**
     * @inheritDoc
     */
    _onBeforeRefresh() {
        super._onBeforeRefresh();

        // The map keeps the previous layer group on the map when it rebuilds them
        this.layerGroup.clearLayers();
        this._drawnLayerGroup = null;
        this._drawnFloorId = null;
    }

    /**
     * Draws the current floor, fetching its segments first when this floor was never shown.
     * @private
     */
    _showCurrentFloor() {
        let floorId = (getState().getCurrentFloor() as Floor).id;

        if (this._responsesByFloorId.hasOwnProperty(floorId)) {
            this._draw(floorId, this._responsesByFloorId[floorId]);
        } else {
            // On page load every group is shown once before the user's hidden groups are applied
            setTimeout(() => {
                if (this._visible && !this._requestedFloorIds.hasOwnProperty(floorId)) {
                    this._requestedFloorIds[floorId] = true;
                    this._fetch(floorId);
                }
            }, 0);
        }
    }

    /**
     * @private
     */
    _fetch(floorId: number) {
        let isAreaStyle = this._style === WALK_GRAPH_LAYER_STYLE_AREA;

        ajaxRequest<WalkGraphFloorResponse | WalkGraphFloorAreaResponse>({
            type: 'GET',
            url: isAreaStyle ? `/ajax/floor/${floorId}/walkgraph/area` : `/ajax/floor/${floorId}/walkgraph`,
            // A facade floor's area is placed through the floor unions of the mapping version on display
            data: isAreaStyle ? {mapping_version_id: getState().getMapContext().getMappingVersion().id} : {},
            dataType: 'json',
            success: (response) => {
                this._responsesByFloorId[floorId] = response;

                this._notifyWhenIncomplete(response);

                // The user may have moved on to another floor, or hidden the group, while this was loading
                if (this._visible && (getState().getCurrentFloor() as Floor).id === floorId) {
                    this._draw(floorId, response);
                }
            },
            error: () => {
                // Allow another attempt the next time the floor is shown
                delete this._requestedFloorIds[floorId];
            },
        });
    }

    /**
     * @private
     */
    _notifyWhenIncomplete(response: WalkGraphFloorResponse | WalkGraphFloorAreaResponse) {
        if (response.run_count > 0 && response.run_count < response.min_runs) {
            showInfoNotification(lang.get('js.walkgraph_incomplete', {
                runCount: String(response.run_count),
                minRuns: String(response.min_runs),
            }));
        }
    }

    /**
     * @private
     */
    _draw(floorId: number, response: WalkGraphFloorResponse | WalkGraphFloorAreaResponse) {
        // The map rebuilds the layer group on every refresh, so an unchanged one still holds this floor's drawing
        if (this._drawnLayerGroup === this.layerGroup && this._drawnFloorId === floorId) {
            return;
        }

        this.layerGroup.clearLayers();

        if (this._style === WALK_GRAPH_LAYER_STYLE_AREA) {
            this._drawArea(response as WalkGraphFloorAreaResponse);
        } else {
            this._drawSegments(response as WalkGraphFloorResponse);
        }

        this._drawnLayerGroup = this.layerGroup;
        this._drawnFloorId = floorId;
    }

    /**
     * @private
     */
    _drawArea(response: WalkGraphFloorAreaResponse) {
        if (response.rings.length === 0) {
            return;
        }

        let area = c.map.walkgraph.area;
        // One polygon for all rings: holes wind against their outline, and the overlapping areas of a facade's floors
        // wind the same way, so a non-zero fill cuts the holes without cutting one floor out of another
        this.layerGroup.addLayer(L.polygon(response.rings, {
            renderer: this._getCanvasRenderer(),
            color: c.map.walkgraph.color,
            weight: area.weight,
            opacity: area.opacity,
            fillColor: c.map.walkgraph.color,
            fillOpacity: area.fillOpacity,
            fillRule: 'nonzero',
            interactive: false,
        }));
    }

    /**
     * @private
     */
    _drawSegments(response: WalkGraphFloorResponse) {
        let bands = c.map.walkgraph.bands;
        let segmentsByBand = this._getSegmentsByBand(response, bands.length);
        for (let i = 0; i < bands.length; i++) {
            if (segmentsByBand[i].length === 0) {
                continue;
            }

            this.layerGroup.addLayer(L.polyline(segmentsByBand[i], {
                renderer: this._getCanvasRenderer(),
                color: c.map.walkgraph.color,
                weight: bands[i].weight,
                opacity: bands[i].opacity,
                interactive: false,
            }));
        }
    }

    /**
     * Splits the segments into bands by how many runs walked them, on a log scale: a few corridors carry most runs,
     * and a linear scale would leave everything else in the faintest band.
     *
     * @returns Per band, the [[fromLat, fromLng], [toLat, toLng]] of its segments
     * @private
     */
    _getSegmentsByBand(response: WalkGraphFloorResponse, bandCount: number): L.LatLngTuple[][][] {
        let segmentsByBand: L.LatLngTuple[][][] = [];
        for (let i = 0; i < bandCount; i++) {
            segmentsByBand.push([]);
        }

        let maxRunCountLog = Math.log1p(Math.max(1, response.max_run_count));
        for (let segment of response.segments) {
            let [runCount, fromLat, fromLng, toLat, toLng] = segment;
            let band = Math.min(bandCount - 1, Math.floor((Math.log1p(runCount) / maxRunCountLog) * bandCount));

            segmentsByBand[band].push([[fromLat, fromLng], [toLat, toLng]]);
        }

        return segmentsByBand;
    }

    /**
     * @private
     */
    _getCanvasRenderer(): L.Canvas {
        if (this._canvasRenderer === null) {
            this._canvasRenderer = L.canvas({pane: this._getMapPane()});
        }

        return this._canvasRenderer;
    }
}
