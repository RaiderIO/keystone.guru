import {c} from '../constants.js';
import {KillZoneVisual} from '../killzonevisuals/killzonevisual.js';
import {Signalable} from '../signalable.js';
import {StateManager} from '../statemanager.js';
import {RouteOverlayPolyline} from './routeoverlaypolyline.js';
import {RouteOverlayPull} from './routeoverlaypull.js';

/** @typedef {import('../killzonevisuals/killzonevisual.js').KillZoneVisualOwner} KillZoneVisualOwner */
/** @typedef {import('../../types/mapping.d.ts').Floor} Floor */

/**
 * @typedef {Object} RouteOverlayStyle
 * @property {Number} slot
 * @property {String} color
 * @property {String|null} dashArray SVG dash pattern of the route's outlines and lines; null for solid
 * @property {Number} chipAngle Degrees clockwise from three o'clock at which the pull number chips sit
 */

/**
 * One route drawn read-only on a map from its map context: its pulls as outlines with number chips, the lines between
 * its pulls, and its own paths, brushlines, arrows and map icons, all in the route's colour. It holds no map objects,
 * so nothing it draws can be selected, edited or saved, nor collide with the ids of the map's own objects.
 *
 * It is on the map while it is both visible (the route is switched on) and active (its manager draws overlays at all).
 */
export class RouteOverlay extends Signalable {
    /**
     * @param {DungeonMap} map
     * @param {Object} dungeonRoute The route's map context, as /ajax/dungeonroute/{publicKey}/mapcontext returns it
     * @param {RouteOverlayStyle} style
     * @param {Boolean} active
     */
    constructor(map, dungeonRoute, style, active = true) {
        super();

        /** @type {DungeonMap} */
        this.map = map;
        this.dungeonRoute = dungeonRoute;
        /** @type {RouteOverlayStyle} */
        this.style = style;
        /** @type {L.LayerGroup} Everything the overlay draws */
        this.layerGroup = new L.LayerGroup();

        /** @type {String} */
        this._pane = RouteOverlay._getOrCreatePane(this.map.leafletMap, `${c.map.routeOverlay.pane}${style.slot}`, 'route_overlay_pane');
        /** @type {String} */
        this._labelPane = RouteOverlay._getOrCreatePane(this.map.leafletMap, `${c.map.routeOverlay.labelPane}${style.slot}`, 'route_overlay_label_pane');

        this._visible = true;
        this._active = active;
        this._shown = false;
        /** @type {String|null} */
        this._emphasis = null;
        // A pane outlives the overlay in its slot, so it may still carry the emphasis of an earlier one
        this.setEmphasis(null);
        /** @type {KillZoneVisual[]} */
        this._pullVisuals = [];
        /** @type {L.Layer[]} Everything drawn besides the pulls */
        this._layers = [];

        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this.redraw.bind(this));

        this._applyShown();
    }

    /**
     * @returns {String}
     */
    getPublicKey() {
        return this.dungeonRoute.publicKey;
    }

    /**
     * @returns {Object}
     */
    getDungeonRoute() {
        return this.dungeonRoute;
    }

    /**
     * @returns {RouteOverlayStyle}
     */
    getStyle() {
        return this.style;
    }

    /**
     * @returns {Number}
     */
    getSlot() {
        return this.style.slot;
    }

    /**
     * @returns {String}
     */
    getTitle() {
        return this.dungeonRoute.title ?? '';
    }

    /**
     * @returns {String|null}
     */
    getAuthorName() {
        return this.dungeonRoute.authorName ?? null;
    }

    /**
     * @returns {String|null} The route's own page
     */
    getUrl() {
        return this.dungeonRoute.url ?? null;
    }

    /**
     * @returns {Number}
     */
    getPullCount() {
        return this._getKillZones().length;
    }

    /**
     * @returns {Number}
     */
    getEnemyForces() {
        return this.dungeonRoute.enemyForces ?? 0;
    }

    /**
     * @returns {Number[]} Every enemy the route pulls, once
     */
    getEnemyIds() {
        let enemyIds = new Set();
        let killZones = this._getKillZones();

        for (let i = 0; i < killZones.length; i++) {
            let enemies = killZones[i].enemies ?? [];
            for (let j = 0; j < enemies.length; j++) {
                enemyIds.add(enemies[j]);
            }
        }

        return [...enemyIds];
    }

    /**
     * @returns {String} The Leaflet pane of the route's lines and outlines
     */
    getPane() {
        return this._pane;
    }

    /**
     * @returns {String} The Leaflet pane of the route's pull chips and map icons
     */
    getLabelPane() {
        return this._labelPane;
    }

    /**
     * @returns {String|null}
     */
    getEmphasis() {
        return this._emphasis;
    }

    /**
     * Raises the route above the others, or recedes it behind them, as a whole: every line, outline, chip and icon.
     *
     * @param {String|null} emphasis 'emphasised', 'dimmed', or null for neither
     */
    setEmphasis(emphasis) {
        this._emphasis = emphasis;

        let panes = [this.map.leafletMap.getPane(this._pane), this.map.leafletMap.getPane(this._labelPane)];
        for (let i = 0; i < panes.length; i++) {
            panes[i].classList.toggle('route_overlay_pane_emphasised', emphasis === 'emphasised');
            panes[i].classList.toggle('route_overlay_pane_dimmed', emphasis === 'dimmed');
        }
    }

    /**
     * @returns {Boolean} Whether the route is switched on, whether or not its manager draws overlays right now
     */
    isVisible() {
        return this._visible;
    }

    /**
     * @returns {Boolean} Whether the overlay is on the map
     */
    isShown() {
        return this._shown;
    }

    /**
     * Switches the route on or off.
     *
     * @param {Boolean} visible
     */
    setVisible(visible) {
        this._visible = visible;
        this._applyShown();
    }

    /**
     * Lets the overlay be on the map, or takes it off whatever its visibility.
     *
     * @param {Boolean} active
     */
    setActive(active) {
        this._active = active;
        this._applyShown();
    }

    /**
     * Throws away everything drawn and draws it anew for the current floor.
     */
    redraw() {
        if (!this._shown) {
            return;
        }

        this._clear();
        this._draw(/** @type {Floor} */ (getState().getCurrentFloor()).id);
    }

    /**
     * Takes the overlay off the map for good.
     */
    cleanup() {
        this._active = false;
        this._applyShown();
        this.setEmphasis(null);
        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
        super.cleanup();
    }

    /**
     * @private
     */
    _applyShown() {
        let shown = this._visible && this._active;
        if (shown === this._shown) {
            return;
        }

        this._shown = shown;
        if (shown) {
            // On the map before anything is drawn, so that the pull chips can be bound to their outlines
            this.map.leafletMap.addLayer(this.layerGroup);
            this._draw(/** @type {Floor} */ (getState().getCurrentFloor()).id);
        } else {
            this._clear();
            this.map.leafletMap.removeLayer(this.layerGroup);
        }
    }

    /**
     * @param {Number} floorId
     * @private
     */
    _draw(floorId) {
        this._drawPulls();
        this._drawPullPaths(floorId);
        this._drawPolylines(this.dungeonRoute.paths ?? [], floorId, true);
        this._drawPolylines(this.dungeonRoute.brushlines ?? [], floorId, false);
        this._drawArrows(this.dungeonRoute.arrows ?? [], floorId);
        this._drawMapIcons(this.dungeonRoute.mapIcons ?? [], floorId);
    }

    /**
     * @private
     */
    _clear() {
        for (let i = 0; i < this._pullVisuals.length; i++) {
            this._pullVisuals[i].remove();
        }
        this._pullVisuals = [];

        for (let i = 0; i < this._layers.length; i++) {
            this.layerGroup.removeLayer(this._layers[i]);
        }
        this._layers = [];
    }

    /**
     * @private
     */
    _drawPulls() {
        let killZones = this._getKillZones();

        for (let i = 0; i < killZones.length; i++) {
            let pull = new RouteOverlayPull(this, killZones[i]);
            // KillZoneVisualOwner types the id as a Number; the pull's String id never matches a selected pull
            let visual = new KillZoneVisual(this.map, /** @type {KillZoneVisualOwner} */ (/** @type {unknown} */ (pull)), {
                selectable: false,
                labelTemplate: 'map_route_overlay_pull_chip',
                labelTooltipOptions: pull.getLabelTooltipOptions(),
            });
            visual.redraw();

            this._pullVisuals.push(visual);
        }
    }

    /**
     * The lines from pull to pull, as far as they run on the given floor.
     *
     * @param {Number} floorId
     * @private
     */
    _drawPullPaths(floorId) {
        let killZonePaths = this.dungeonRoute.killZonePaths ?? [];

        for (let i = 0; i < killZonePaths.length; i++) {
            // A walked segment is a bare array of points, a transport ride {points: [...], transport: true}
            let segment = killZonePaths[i];
            let points = Array.isArray(segment) ? segment : (segment.points ?? []);

            // A transport's mapped path may leave the floor and come back, so every run is its own line
            for (let floorPoints of this._getFloorRuns(points, floorId)) {
                if (floorPoints.length < 2) {
                    continue;
                }

                this._addLayer(this._createLine(floorPoints.map(point => [point.lat, point.lng]), c.map.routeOverlay.pathWeight, true));
            }
        }
    }

    /**
     * @param {Object[]} points
     * @param {Number} floorId
     * @returns {Object[][]} Each run of consecutive points on the floor, in order
     * @private
     */
    _getFloorRuns(points, floorId) {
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
     * @param {Object[]} mapObjects Paths or brushlines of the route's map context
     * @param {Number} floorId
     * @param {Boolean} offset Whether to draw the lines beside those of the other slots
     * @private
     */
    _drawPolylines(mapObjects, floorId, offset) {
        for (let i = 0; i < mapObjects.length; i++) {
            let latLngs = this._getPolylineLatLngs(mapObjects[i], floorId);
            if (latLngs !== null) {
                this._addLayer(this._createLine(latLngs, mapObjects[i].polyline.weight, offset));
            }
        }
    }

    /**
     * @param {Object[]} arrows
     * @param {Number} floorId
     * @private
     */
    _drawArrows(arrows, floorId) {
        for (let i = 0; i < arrows.length; i++) {
            let latLngs = this._getPolylineLatLngs(arrows[i], floorId);
            if (latLngs === null) {
                continue;
            }

            let line = this._createLine(latLngs, arrows[i].polyline.weight, false);
            this._addLayer(line);
            this._addLayer(L.polylineDecorator(line, {
                patterns: [{
                    offset: '100%',
                    repeat: 0,
                    symbol: L.Symbol.arrowHead({
                        pixelSize: 15,
                        pathOptions: {
                            fillOpacity: 1,
                            weight: 0,
                            color: this.style.color,
                            interactive: false,
                            pane: this._pane,
                        },
                    }),
                }],
            }));
        }
    }

    /**
     * Each map icon as it is drawn on the route's own page, ringed in the route's colour, with its comment on hover.
     *
     * @param {Object[]} mapIcons
     * @param {Number} floorId
     * @private
     */
    _drawMapIcons(mapIcons, floorId) {
        let mapContext = getState().getMapContext();

        for (let i = 0; i < mapIcons.length; i++) {
            let mapIcon = mapIcons[i];
            if (mapIcon.floor_id !== floorId) {
                continue;
            }

            /** @type {L.LatLngTuple} */
            let latLng = [mapIcon.lat, mapIcon.lng];
            let mapIconType = mapContext.getMapIconType(parseInt(mapIcon.map_icon_type_id)) ?? null;

            this._addLayer(L.circleMarker(latLng, {
                radius: c.map.routeOverlay.chipDistance,
                color: this.style.color,
                weight: 2,
                fill: false,
                dashArray: this.style.dashArray,
                interactive: false,
                pane: this._pane,
            }));

            let comment = typeof mapIcon.comment === 'string' ? mapIcon.comment.trim() : '';
            let marker = L.marker(latLng, {
                icon: getLeafletIcon(mapIconType, false, false),
                interactive: comment !== '',
                keyboard: false,
                pane: this._labelPane,
            });
            if (comment !== '') {
                // A text node, so the comment is never read as HTML
                marker.bindTooltip(/** @type {HTMLElement} */ (/** @type {Node} */ (document.createTextNode(comment))), {direction: 'top'});
            }
            this._addLayer(marker);
        }
    }

    /**
     * @param {Array} latLngs
     * @param {Number} weight
     * @param {Boolean} offset
     * @returns {L.Polyline}
     * @private
     */
    _createLine(latLngs, weight, offset) {
        return new RouteOverlayPolyline(latLngs, {
            color: this.style.color,
            weight: weight,
            opacity: c.map.routeOverlay.pathOpacity,
            dashArray: this.style.dashArray,
            offset: offset ? this._getLineOffset() : 0,
            interactive: false,
            pane: this._pane,
        });
    }

    /**
     * @returns {Number} Pixels; the slots fan out to both sides of the line, the middle slot on it
     * @private
     */
    _getLineOffset() {
        let middleSlot = (c.map.routeOverlay.slots.length - 1) / 2;

        return (this.style.slot - middleSlot) * c.map.routeOverlay.pathOffsetStep;
    }

    /**
     * @param {Object} mapObject A path, brushline or arrow of the route's map context
     * @param {Number} floorId
     * @returns {Array|null} Null when it is not on the floor or has nothing to draw
     * @private
     */
    _getPolylineLatLngs(mapObject, floorId) {
        if (mapObject.floor_id !== floorId || !mapObject.polyline) {
            return null;
        }

        let vertices = JSON.parse(mapObject.polyline.vertices_json ?? '[]');
        if (vertices.length < 2) {
            return null;
        }

        return vertices.map(vertex => [vertex.lat, vertex.lng]);
    }

    /**
     * @param {L.Layer} layer
     * @private
     */
    _addLayer(layer) {
        this.layerGroup.addLayer(layer);
        this._layers.push(layer);
    }

    /**
     * @returns {Object[]}
     * @private
     */
    _getKillZones() {
        return this.dungeonRoute.killZones ?? [];
    }

    /**
     * @param {L.Map} leafletMap
     * @param {String} name
     * @param {String} className
     * @returns {String} The name
     * @private
     */
    static _getOrCreatePane(leafletMap, name, className) {
        if (!leafletMap.getPane(name)) {
            leafletMap.createPane(name).classList.add(className);
        }

        return name;
    }
}
