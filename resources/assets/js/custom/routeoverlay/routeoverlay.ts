import {c} from '../constants.ts';
import {KillZoneVisual} from '../killzonevisuals/killzonevisual.ts';
import {createMapTextIcon, createMapTextLabel, renderMapTextLabel, trackMapTextScale, type MapTextStyle} from '../models/maptextlabel.ts';
import {Signalable} from '../signalable.ts';
import {StateManager} from '../statemanager.ts';
import {RouteOverlayPolyline} from './routeoverlaypolyline.ts';
import {RouteOverlayPull} from './routeoverlaypull.ts';
import type {KillZoneVisualOwner} from '../killzonevisuals/killzonevisual.ts';
import type {Floor, Vertex} from '../../types/mapping.d.ts';
import type {DungeonRouteProperties} from '../mapcontext/mapcontextdungeonroute.ts';
import type {KillZonePathPoint} from '../mapobjectgroups/killzonepathmapobjectgroup.ts';
import type {
    ArrowPayload,
    BrushlinePayload,
    KillZonePayload,
    MapIconPayload,
    MapTextPayload,
    PathPayload,
    PolygonPayload,
} from '../../types/map-payload.d.ts';

export interface RouteOverlayStyle {
    slot: number;
    color: string;
    /** SVG dash pattern of the route's outlines and lines; null for solid */
    dashArray: string | null;
    /** Degrees clockwise from three o'clock at which the pull number chips sit */
    chipAngle: number;
}

/**
 * One route drawn read-only on a map from its map context: its pulls as outlines with number chips, the lines between
 * its pulls, and its own paths, brushlines, arrows, polygons, map icons and texts, all in the route's colour. It holds no map objects,
 * so nothing it draws can be selected, edited or saved, nor collide with the ids of the map's own objects.
 *
 * It is on the map while it is both visible (the route is switched on) and active (its manager draws overlays at all).
 */
export class RouteOverlay extends Signalable {
    declare map: DungeonMap;
    declare dungeonRoute: DungeonRouteProperties;
    declare style: RouteOverlayStyle;
    declare layerGroup: L.LayerGroup;
    declare _pane: string;
    declare _labelPane: string;
    declare _visible: boolean;
    declare _active: boolean;
    declare _shown: boolean;
    declare _emphasis: string | null;
    declare _pullVisuals: KillZoneVisual[];
    declare _layers: L.Layer[];

    /**
     * @param dungeonRoute The route's map context, as /ajax/dungeonroute/{publicKey}/mapcontext returns it
     */
    constructor(map: DungeonMap, dungeonRoute: DungeonRouteProperties, style: RouteOverlayStyle, active: boolean = true) {
        super();

        this.map = map;
        this.dungeonRoute = dungeonRoute;
        this.style = style;
        /** Everything the overlay draws */
        this.layerGroup = new L.LayerGroup();

        this._pane = RouteOverlay._getOrCreatePane(this.map.leafletMap, `${c.map.routeOverlay.pane}${style.slot}`, 'route_overlay_pane');
        this._labelPane = RouteOverlay._getOrCreatePane(this.map.leafletMap, `${c.map.routeOverlay.labelPane}${style.slot}`, 'route_overlay_label_pane');

        trackMapTextScale(this.map.leafletMap);

        this._visible = true;
        this._active = active;
        this._shown = false;
        this._emphasis = null;
        // A pane outlives the overlay in its slot, so it may still carry the emphasis of an earlier one
        this.setEmphasis(null);
        this._pullVisuals = [];
        /** Everything drawn besides the pulls */
        this._layers = [];

        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this.redraw.bind(this));

        this._applyShown();
    }

    getPublicKey(): string {
        return this.dungeonRoute.publicKey;
    }

    getDungeonRoute(): DungeonRouteProperties {
        return this.dungeonRoute;
    }

    getStyle(): RouteOverlayStyle {
        return this.style;
    }

    getSlot(): number {
        return this.style.slot;
    }

    getTitle(): string {
        return this.dungeonRoute.title ?? '';
    }

    getAuthorName(): string | null {
        return this.dungeonRoute.authorName ?? null;
    }

    /**
     * @returns The route's own page
     */
    getUrl(): string | null {
        return this.dungeonRoute.url ?? null;
    }

    getPullCount(): number {
        return this._getKillZones().length;
    }

    getEnemyForces(): number {
        return this.dungeonRoute.enemyForces ?? 0;
    }

    /**
     * @returns Every enemy the route pulls, once
     */
    getEnemyIds(): number[] {
        let enemyIds = new Set<number>();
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
     * @returns The Leaflet pane of the route's lines and outlines
     */
    getPane(): string {
        return this._pane;
    }

    /**
     * @returns The Leaflet pane of the route's pull chips and map icons
     */
    getLabelPane(): string {
        return this._labelPane;
    }

    getEmphasis(): string | null {
        return this._emphasis;
    }

    /**
     * Raises the route above the others, or recedes it behind them, as a whole: every line, outline, chip and icon.
     *
     * @param emphasis 'emphasised', 'dimmed', or null for neither
     */
    setEmphasis(emphasis: string | null) {
        this._emphasis = emphasis;

        let panes = [this.map.leafletMap.getPane(this._pane), this.map.leafletMap.getPane(this._labelPane)];
        for (let i = 0; i < panes.length; i++) {
            panes[i]!.classList.toggle('route_overlay_pane_emphasised', emphasis === 'emphasised');
            panes[i]!.classList.toggle('route_overlay_pane_dimmed', emphasis === 'dimmed');
        }
    }

    /**
     * @returns Whether the route is switched on, whether or not its manager draws overlays right now
     */
    isVisible(): boolean {
        return this._visible;
    }

    /**
     * @returns Whether the overlay is on the map
     */
    isShown(): boolean {
        return this._shown;
    }

    /**
     * Switches the route on or off.
     */
    setVisible(visible: boolean) {
        this._visible = visible;
        this._applyShown();
    }

    /**
     * Lets the overlay be on the map, or takes it off whatever its visibility.
     */
    setActive(active: boolean) {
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
        this._draw((getState().getCurrentFloor() as Floor).id);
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
            this._draw((getState().getCurrentFloor() as Floor).id);
        } else {
            this._clear();
            this.map.leafletMap.removeLayer(this.layerGroup);
        }
    }

    /**
     * @private
     */
    _draw(floorId: number) {
        this._drawPolygons(this.dungeonRoute.polygons ?? [], floorId);
        this._drawPulls();
        this._drawPullPaths(floorId);
        this._drawPolylines(this.dungeonRoute.paths ?? [], floorId, true);
        this._drawPolylines(this.dungeonRoute.brushlines ?? [], floorId, false);
        this._drawArrows(this.dungeonRoute.arrows ?? [], floorId);
        this._drawMapIcons(this.dungeonRoute.mapIcons ?? [], floorId);
        this._drawMapTexts(this.dungeonRoute.mapTexts ?? [], floorId);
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
            let visual = new KillZoneVisual(this.map, pull, {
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
     * @private
     */
    _drawPullPaths(floorId: number) {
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
     * @returns Each run of consecutive points on the floor, in order
     * @private
     */
    _getFloorRuns(points: KillZonePathPoint[], floorId: number): KillZonePathPoint[][] {
        let runs: KillZonePathPoint[][] = [];
        let run: KillZonePathPoint[] = [];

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
     * @param mapObjects Paths or brushlines of the route's map context
     * @param offset Whether to draw the lines beside those of the other slots
     * @private
     */
    _drawPolylines(mapObjects: (PathPayload | BrushlinePayload)[], floorId: number, offset: boolean) {
        for (let i = 0; i < mapObjects.length; i++) {
            let latLngs = this._getPolylineLatLngs(mapObjects[i], floorId);
            if (latLngs !== null) {
                this._addLayer(this._createLine(latLngs, mapObjects[i].polyline!.weight, offset));
            }
        }
    }

    /**
     * @private
     */
    _drawArrows(arrows: ArrowPayload[], floorId: number) {
        for (let i = 0; i < arrows.length; i++) {
            let latLngs = this._getPolylineLatLngs(arrows[i], floorId);
            if (latLngs === null) {
                continue;
            }

            let line = this._createLine(latLngs, arrows[i].polyline!.weight, false);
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
     * @private
     */
    _drawPolygons(polygons: PolygonPayload[], floorId: number) {
        for (let polygon of polygons) {
            let latLngs = this._getPolylineLatLngs(polygon, floorId);
            if (latLngs === null) {
                continue;
            }

            this._addLayer(L.polygon(latLngs, {
                color: this.style.color,
                weight: polygon.polyline!.weight,
                opacity: c.map.routeOverlay.pathOpacity,
                fillOpacity: polygon.fill_opacity / 100,
                dashArray: this.style.dashArray as string | undefined,
                interactive: false,
                pane: this._pane,
            }));
        }
    }

    /**
     * Each map icon as it is drawn on the route's own page, ringed in the route's colour, with its comment on hover.
     *
     * @private
     */
    _drawMapIcons(mapIcons: MapIconPayload[], floorId: number) {
        let mapContext = getState().getMapContext();

        for (let i = 0; i < mapIcons.length; i++) {
            let mapIcon = mapIcons[i];
            if (mapIcon.floor_id !== floorId) {
                continue;
            }

            let latLng: L.LatLngTuple = [mapIcon.lat, mapIcon.lng];
            let mapIconType = mapContext.getMapIconType(mapIcon.map_icon_type_id) ?? null;

            this._addLayer(L.circleMarker(latLng, {
                radius: c.map.routeOverlay.chipDistance,
                color: this.style.color,
                weight: 2,
                fill: false,
                dashArray: this.style.dashArray as string | undefined,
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
                marker.bindTooltip(document.createTextNode(comment) as Node as HTMLElement, {direction: 'top'});
            }
            this._addLayer(marker);
        }
    }

    /**
     * @private
     */
    _drawMapTexts(mapTexts: MapTextPayload[], floorId: number) {
        for (let mapText of mapTexts) {
            if (mapText.floor_id !== floorId) {
                continue;
            }

            let label = createMapTextLabel();
            renderMapTextLabel(label, {...(mapText as unknown as MapTextStyle), color: this.style.color});
            this._addLayer(L.marker([mapText.lat, mapText.lng], {
                icon: createMapTextIcon(label),
                interactive: false,
                keyboard: false,
                pane: this._labelPane,
            }));
        }
    }

    /**
     * @private
     */
    _createLine(latLngs: [number, number][], weight: number, offset: boolean): L.Polyline {
        return new RouteOverlayPolyline(latLngs, {
            color: this.style.color,
            weight: weight,
            opacity: c.map.routeOverlay.pathOpacity,
            dashArray: this.style.dashArray as string | undefined,
            offset: offset ? this._getLineOffset() : 0,
            interactive: false,
            pane: this._pane,
        });
    }

    /**
     * @returns Pixels; the slots fan out to both sides of the line, the middle slot on it
     * @private
     */
    _getLineOffset(): number {
        let middleSlot = (c.map.routeOverlay.slots.length - 1) / 2;

        return (this.style.slot - middleSlot) * c.map.routeOverlay.pathOffsetStep;
    }

    /**
     * @param mapObject A path, brushline, arrow or polygon of the route's map context
     * @returns Null when it is not on the floor or has nothing to draw
     * @private
     */
    _getPolylineLatLngs(mapObject: PathPayload | BrushlinePayload | ArrowPayload | PolygonPayload, floorId: number): [number, number][] | null {
        if (mapObject.floor_id !== floorId || !mapObject.polyline) {
            return null;
        }

        let vertices: Vertex[] = JSON.parse(mapObject.polyline.vertices_json ?? '[]');
        if (vertices.length < 2) {
            return null;
        }

        return vertices.map(vertex => [vertex.lat, vertex.lng]);
    }

    /**
     * @private
     */
    _addLayer(layer: L.Layer) {
        this.layerGroup.addLayer(layer);
        this._layers.push(layer);
    }

    /**
     * @private
     */
    _getKillZones(): KillZonePayload[] {
        return this.dungeonRoute.killZones ?? [];
    }

    /**
     * @returns The name
     * @private
     */
    static _getOrCreatePane(leafletMap: L.Map, name: string, className: string): string {
        if (!leafletMap.getPane(name)) {
            leafletMap.createPane(name).classList.add(className);
        }

        return name;
    }
}
