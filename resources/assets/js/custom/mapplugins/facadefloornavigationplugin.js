import {c} from '../constants.ts';
import {LatLng} from '../structs/latlng.ts';
import {CoordinatesService} from '../coordinates/coordinatesservice.ts';
import {MapPlugin} from './mapplugin.js';

/** @typedef {import('../../types/mapping.d.ts').Floor} Floor */
/** @typedef {import('../../types/mapping.d.ts').FloorUnion} FloorUnion */
/** @typedef {import('../../types/mapping.d.ts').FloorUnionArea} FloorUnionArea */

/**
 * On a facade floor with facade_navigation enabled, highlights the floor union under the mouse and opens the floor
 * behind it on click. Hit testing runs on the map's own mouse events rather than on the polygons, because the
 * heatmap canvas may be layered on top of them and would swallow their events.
 */
export class FacadeFloorNavigationPlugin extends MapPlugin {
    constructor(map) {
        super(map);

        /** @type {L.LayerGroup|null} */
        this.layerGroup = null;
        /** @type {Object|null} The floor union currently highlighted */
        this.hoveredFloorUnion = null;
        /** @type {CoordinatesService|null} */
        this._coordinatesService = null;

        this._onMouseMoveRef = this._onLeafletMapMouseMove.bind(this);
        this._onMouseOutRef = this._onLeafletMapMouseOut.bind(this);
        this._onClickRef = this._onLeafletMapClick.bind(this);
    }

    /**
     * @returns {Boolean}
     */
    isActive() {
        let state = getState();
        if (state.isMapAdmin() || !state.isCurrentDungeonFacadeEnabled()) {
            return false;
        }

        let currentFloor = /** @type {Floor|false} */ (state.getCurrentFloor());

        return !!currentFloor && !!currentFloor.facade && !!currentFloor.facade_navigation;
    }

    addToMap() {
        if (!this.isActive()) {
            return;
        }

        this.layerGroup = L.layerGroup().addTo(this.map.leafletMap);

        this.map.leafletMap
            .on('mousemove', this._onMouseMoveRef)
            .on('mouseout', this._onMouseOutRef)
            .on('click', this._onClickRef);
    }

    removeFromMap() {
        this.map.leafletMap
            .off('mousemove', this._onMouseMoveRef)
            .off('mouseout', this._onMouseOutRef)
            .off('click', this._onClickRef);

        this._setHoveredFloorUnion(null);

        if (this.layerGroup !== null) {
            this.map.leafletMap.removeLayer(this.layerGroup);
            this.layerGroup = null;
        }
    }

    /**
     * @returns {CoordinatesService}
     * @private
     */
    _getCoordinatesService() {
        return this._coordinatesService ??= new CoordinatesService(getState().getMapContext());
    }

    /**
     * @param {Object} floorUnion
     * @returns {Array<Array<{lat: Number, lng: Number}>>}
     * @private
     */
    _getFloorUnionAreaVertices(floorUnion) {
        let mapContext = getState().getMapContext();
        let floorUnionAreas = floorUnion.floor_union_areas ??
            (/** @type {FloorUnionArea[]} */ (mapContext.getFloorUnionAreas() ?? [])).filter(floorUnionArea => floorUnionArea.floor_union_id === floorUnion.id);

        return floorUnionAreas
            .map(floorUnionArea => floorUnionArea._cachedVertices ??= CoordinatesService.parseVerticesJson(floorUnionArea.vertices_json))
            .filter(vertices => vertices.length >= 3);
    }

    /**
     * Same resolution order as CoordinatesService.convertFacadeMapLocationToMapLocation(), so the highlighted floor
     * is the floor a click navigates to.
     *
     * @param {LatLng} latLng
     * @returns {Object|null}
     * @private
     */
    _getFloorUnionAtLatLng(latLng) {
        let coordinatesService = this._getCoordinatesService();
        let floorId = latLng.getFloor().id;

        for (let floorUnion of /** @type {FloorUnion[]} */ (getState().getMapContext().getFloorUnions() ?? [])) {
            if (floorUnion.floor_id !== floorId || floorUnion.target_floor_id === null) {
                continue;
            }

            for (let vertices of this._getFloorUnionAreaVertices(floorUnion)) {
                if (coordinatesService.polygonContainsPoint(latLng, vertices)) {
                    return floorUnion;
                }
            }
        }

        return null;
    }

    /**
     * @param {L.LatLng} leafletLatLng
     * @returns {LatLng}
     * @private
     */
    _toLatLng(leafletLatLng) {
        return new LatLng(leafletLatLng.lat, leafletLatLng.lng, /** @type {Floor} */ (getState().getCurrentFloor()));
    }

    /**
     * @param {Object|null} floorUnion
     * @private
     */
    _setHoveredFloorUnion(floorUnion) {
        if (this.hoveredFloorUnion === floorUnion) {
            return;
        }

        this.hoveredFloorUnion = floorUnion;

        if (this.layerGroup !== null) {
            this.layerGroup.clearLayers();
        }

        this.map.leafletMap.getContainer().classList.toggle('facade_floor_navigation_hover', floorUnion !== null);

        if (floorUnion === null || this.layerGroup === null) {
            return;
        }

        let targetFloor = getState().getMapContext().getFloorById(floorUnion.target_floor_id);
        for (let vertices of this._getFloorUnionAreaVertices(floorUnion)) {
            let polygon = L.polygon(vertices, c.map.facadefloornavigation.polygonOptions);
            if (targetFloor) {
                polygon.bindTooltip(lang.get(targetFloor.name), /** @type {L.TooltipOptions} */ (c.map.facadefloornavigation.tooltipOptions));
            }

            this.layerGroup.addLayer(polygon);
        }
    }

    /**
     * @param {L.LeafletMouseEvent} event
     * @private
     */
    _onLeafletMapMouseMove(event) {
        if (this.map.getMapState() !== null) {
            this._setHoveredFloorUnion(null);

            return;
        }

        this._setHoveredFloorUnion(this._getFloorUnionAtLatLng(this._toLatLng(event.latlng)));
    }

    _onLeafletMapMouseOut() {
        this._setHoveredFloorUnion(null);
    }

    /**
     * @param {L.LeafletMouseEvent} event
     * @private
     */
    _onLeafletMapClick(event) {
        if (this.map.getMapState() !== null) {
            return;
        }

        let floorUnion = this._getFloorUnionAtLatLng(this._toLatLng(event.latlng));
        if (floorUnion === null || !getState().isVisibleFloorId(floorUnion.target_floor_id)) {
            return;
        }

        getState().setFloorId(floorUnion.target_floor_id);
    }
}
