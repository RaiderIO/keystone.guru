import {RouteOverlayRing} from '../../routeoverlay/routeoverlayring.ts';
import {EnemyCanvasSpriteCache} from './enemycanvasspritecache.ts';
import type {EnemyCanvasSprite} from './enemycanvasspritecache.ts';
import type {EnemyCanvasBoxStyle} from './enemycanvasstyleprobe.ts';
import type {RouteOverlayRingArc} from '../../routeoverlay/routeoverlayring.ts';

export interface EnemyPathAppearance {
    /** Diameter including the border, in CSS pixels. */
    outerDiameter: number;
    borderWidth: number;
    borderColor: string;
    /** Ring between the border and the image through which outerBackgroundColor shows. */
    innerMargin: number;
    outerBackgroundColor: string | null;
    /** 0 to 1. */
    opacity: number;
    sprite: EnemyCanvasSprite;
    /**
     * Positioned from the top
     * left corner of the enemy's outer circle, drawn on top of everything else.
     */
    badges?: Array<{box: EnemyCanvasBoxStyle, left: number, top: number}>;
    /** The halo around a selectable enemy, centred on it. */
    selection?: EnemyCanvasBoxStyle | null;
    /** The route overlay ring, just outside the border. */
    ring?: {width: number, arcs: RouteOverlayRingArc[]} | null;
}

export type EnemyPath = L.CircleMarker & {
    options: L.CircleMarkerOptions & {spriteCache: EnemyCanvasSpriteCache},
    setAppearance(appearance: EnemyPathAppearance): void,
    setProjectedCallback(callback: ((layerPoint: L.Point, radius: number) => void) | null): void,
};

/**
 * One enemy drawn on the shared enemy L.Canvas: the aggressiveness ring, the pre-rendered image
 * layer from the sprite cache (with the state border and text), the border, the selection halo and
 * badges. None of them overlap except the badges, so the enemy's opacity reads as one layer's. A
 * CircleMarker underneath, so Leaflet's canvas renderer projects and culls it like any other circle,
 * and hit-tests it on what is drawn (`_containsPoint`). Mouse events carry the enemy's own position
 * and do not bubble to the map, as they do on an L.Marker, so listeners and popups cannot tell it
 * from a DOM enemy.
 */
export let EnemyPath = (L.CircleMarker.extend({
    options: {
        stroke: false,
        fill: false,
        interactive: true,
        bubblingMouseEvents: false,
    },

    initialize: function (latLng: L.LatLng, options: L.CircleMarkerOptions & {spriteCache: EnemyCanvasSpriteCache}) {
        L.CircleMarker.prototype.initialize.call(this, latLng, options);

        this._appearance = null as EnemyPathAppearance | null;
        this._onProjected = null as ((layerPoint: L.Point, radius: number) => void) | null;
    },

    setAppearance: function (appearance: EnemyPathAppearance) {
        this._appearance = appearance;

        let radius = EnemyPath.getDrawnRadius(appearance);
        if (radius !== this._radius) {
            this.setRadius(radius);
        } else {
            this.redraw();
        }
    },

    /**
     * @param callback Receives the layer point and radius each time the path is projected.
     */
    setProjectedCallback: function (callback: ((layerPoint: L.Point, radius: number) => void) | null) {
        this._onProjected = callback;
    },

    /**
     * The map gives a path with a radius over 10px the mouse position, and an L.Marker its own.
     * @inheritDoc
     */
    fire: function (type: string, data?: any, propagate?: boolean) {
        if (this._map && data && data.originalEvent && data.latlng) {
            data.latlng = this.getLatLng();
            data.layerPoint = this._map.latLngToLayerPoint(data.latlng);
            data.containerPoint = this._map.layerPointToContainerPoint(data.layerPoint);
        }

        return L.CircleMarker.prototype.fire.call(this, type, data, propagate);
    },

    /**
     * The drawn circle and the badges hanging over its edge, as the DOM icon's children catch the
     * mouse too. Not the selection halo, nor the rest of the radius Leaflet culls with.
     * @param point A layer point.
     */
    _containsPoint: function (point: L.Point): boolean {
        let appearance = this._appearance;
        if (appearance === null || !this._point) {
            return false;
        }

        let radius = appearance.outerDiameter / 2;
        let dx = point.x - this._point.x;
        let dy = point.y - this._point.y;
        if (dx * dx + dy * dy <= radius * radius) {
            return true;
        }

        let badges = appearance.badges ?? [];
        for (let i = 0; i < badges.length; i++) {
            let badge = badges[i];
            let left = badge.left - radius;
            let top = badge.top - radius;
            if (dx >= left && dx <= left + badge.box.width && dy >= top && dy <= top + badge.box.height) {
                return true;
            }
        }

        return false;
    },

    /**
     * The top of the enemy, where EnemyVisual anchors the DOM icon's tooltip.
     */
    _getTooltipAnchor: function (): L.Point {
        return L.point(0, this._appearance === null ? 0 : -this._appearance.outerDiameter / 2);
    },

    /**
     * The top of the enemy, where EnemyVisual anchors the DOM icon's popup.
     */
    _getPopupAnchor: function (): L.Point {
        return this._getTooltipAnchor();
    },

    _project: function () {
        L.CircleMarker.prototype._project.call(this);

        if (this._onProjected !== null) {
            let appearance = this._appearance;
            this._onProjected(this._point, appearance === null ? this._radius : appearance.outerDiameter / 2);
        }
    },

    _updatePath: function () {
        let renderer = this._renderer;
        if (!renderer._drawing || this._empty() || this._appearance === null) {
            return;
        }

        let appearance = this._appearance;
        let ctx = renderer._ctx;
        let x = this._point.x;
        let y = this._point.y;
        let radius = appearance.outerDiameter / 2;
        let paddingRadius = radius - appearance.borderWidth;

        ctx.globalAlpha = appearance.opacity;

        let spriteDiameter = EnemyCanvasSpriteCache.quantiseSize(paddingRadius * 2 - appearance.innerMargin * 2);

        if (appearance.outerBackgroundColor !== null && paddingRadius > spriteDiameter / 2) {
            ctx.beginPath();
            ctx.arc(x, y, paddingRadius, 0, Math.PI * 2);
            ctx.arc(x, y, spriteDiameter / 2, 0, Math.PI * 2, true);
            ctx.fillStyle = appearance.outerBackgroundColor;
            ctx.fill();
        }

        let sprite = this.options.spriteCache.get(appearance.sprite, spriteDiameter);
        if (sprite !== null) {
            ctx.drawImage(sprite, x - spriteDiameter / 2, y - spriteDiameter / 2, spriteDiameter, spriteDiameter);
        } else if (appearance.sprite.backgroundColors[0] !== null) {
            ctx.beginPath();
            ctx.arc(x, y, spriteDiameter / 2, 0, Math.PI * 2);
            ctx.fillStyle = appearance.sprite.backgroundColors[0];
            ctx.fill();
        }

        if (appearance.borderWidth > 0) {
            ctx.beginPath();
            ctx.arc(x, y, radius - appearance.borderWidth / 2, 0, Math.PI * 2);
            ctx.lineWidth = appearance.borderWidth;
            ctx.strokeStyle = appearance.borderColor;
            ctx.stroke();
        }

        let ring = appearance.ring ?? null;
        if (ring !== null) {
            RouteOverlayRing.drawOnCanvas(ctx, x, y, radius, ring.width, ring.arcs);
        }

        let selection = appearance.selection ?? null;
        if (selection !== null && selection.borderWidth > 0 && selection.borderColor !== null) {
            let halfWidth = selection.width / 2 - selection.borderWidth / 2;
            let halfHeight = selection.height / 2 - selection.borderWidth / 2;
            EnemyCanvasSpriteCache.roundedRect(
                ctx, x - halfWidth, y - halfHeight, halfWidth * 2, halfHeight * 2,
                Math.max(0, Math.min(selection.borderRadius, halfWidth, halfHeight))
            );
            ctx.lineWidth = selection.borderWidth;
            ctx.strokeStyle = selection.borderColor;
            ctx.setLineDash(selection.borderDashed ?
                EnemyCanvasSpriteCache.getDashPattern((halfWidth + halfHeight) * 4, selection.borderWidth) : []);
            ctx.stroke();
            ctx.setLineDash([]);
        }

        let badges = appearance.badges ?? [];
        let left = x - radius;
        let top = y - radius;
        for (let i = 0; i < badges.length; i++) {
            let badge = badges[i];
            let badgeCanvas = this.options.spriteCache.getBadge(badge.box);
            if (badgeCanvas !== null) {
                ctx.drawImage(badgeCanvas, left + badge.left, top + badge.top, badge.box.width, badge.box.height);
            }
        }

        ctx.globalAlpha = 1;
    },
}) as typeof L.Class & {
    new (latLng: L.LatLngExpression, options: L.CircleMarkerOptions & {spriteCache: EnemyCanvasSpriteCache}): EnemyPath,
    getDrawnRadius(appearance: EnemyPathAppearance): number,
});

/**
 * Leaflet only redraws and culls the part of the canvas inside a path's radius, so badges that hang
 * over the enemy's edge and the selection halo around it must fall inside it too.
 * @returns The radius Leaflet projects, redraws and culls the path with.
 */
EnemyPath.getDrawnRadius = function (appearance) {
    let radius = appearance.outerDiameter / 2;
    let ring = appearance.ring ?? null;
    let reach = ring !== null && ring.arcs.length > 0 ? radius + ring.width : radius;

    let selection = appearance.selection ?? null;
    if (selection !== null) {
        reach = Math.max(reach, Math.hypot(selection.width, selection.height) / 2);
    }

    let badges = appearance.badges ?? [];
    for (let i = 0; i < badges.length; i++) {
        let badge = badges[i];
        let corners = [
            [badge.left, badge.top],
            [badge.left + badge.box.width, badge.top + badge.box.height],
            [badge.left, badge.top + badge.box.height],
            [badge.left + badge.box.width, badge.top],
        ];
        for (let j = 0; j < corners.length; j++) {
            reach = Math.max(reach, Math.hypot(corners[j][0] - radius, corners[j][1] - radius));
        }
    }

    return reach;
};

/**
 * The enemy canvas sits above the overlay pane's pulls and patrols, and Leaflet's canvas renderer
 * never passes a mouse event on to what lies underneath it. So the canvas only takes pointer events
 * while the mouse is over an enemy; everywhere else they fall through to the layers below.
 */
export let EnemyCanvasRenderer = L.Canvas.extend({
    onAdd: function () {
        (L.Canvas.prototype.onAdd as Function).call(this);

        this._capturesPointer = null;
        this._setCapturesPointer(false);
        this._invalidateContainerRect();
        L.DomEvent.on(this._map.getContainer(), 'mousemove', this._onMapContainerMouseMove, this);
        this._map.getContainer().addEventListener('click', this._onMapContainerClickBound = this._onMapContainerClick.bind(this), true);
        this._map.getContainer().addEventListener('contextmenu', this._onMapContainerClickBound, true);
        L.DomEvent.on(this._map.getContainer(), 'mouseenter', this._invalidateContainerRect, this);
        L.DomEvent.on(window, 'scroll resize', this._invalidateContainerRect, this);
    },

    onRemove: function () {
        L.DomEvent.off(this._map.getContainer(), 'mousemove', this._onMapContainerMouseMove, this);
        this._map.getContainer().removeEventListener('click', this._onMapContainerClickBound, true);
        this._map.getContainer().removeEventListener('contextmenu', this._onMapContainerClickBound, true);
        L.DomEvent.off(this._map.getContainer(), 'mouseenter', this._invalidateContainerRect, this);
        L.DomEvent.off(window, 'scroll resize', this._invalidateContainerRect, this);

        (L.Canvas.prototype.onRemove as Function).call(this);
    },

    getEvents: function () {
        let events = L.Canvas.prototype.getEvents!.call(this);
        events.resize = this._invalidateContainerRect;

        return events;
    },

    /**
     * Map#mouseEventToLayerPoint() reads the container's layout on every call, and the mousemove
     * listeners that run ahead of it leave the layout dirty: a forced layout per mouse move.
     */
    mouseEventToLayerPoint: function (event: MouseEvent): L.Point {
        if (this._containerRect === null) {
            let container = this._map.getContainer();
            let rect = container.getBoundingClientRect();
            this._containerRect = {
                left: rect.left,
                top: rect.top,
                scaleX: rect.width / container.offsetWidth || 1,
                scaleY: rect.height / container.offsetHeight || 1,
                clientLeft: container.clientLeft,
                clientTop: container.clientTop,
            };
        }

        let rect = this._containerRect;

        return this._map.containerPointToLayerPoint(L.point(
            (event.clientX - rect.left) / rect.scaleX - rect.clientLeft,
            (event.clientY - rect.top) / rect.scaleY - rect.clientTop
        ));
    },

    /**
     * @param point A layer point.
     * @returns The topmost interactive path at the point, as Leaflet's own hit test picks it.
     */
    getLayerAt: function (point: L.Point): L.Path | null {
        let result = null;

        for (let order = this._drawFirst; order; order = order.next) {
            let layer = order.layer;
            if (layer.options.interactive && layer._containsPoint(point)) {
                result = layer;
            }
        }

        return result;
    },

    /**
     * @private
     */
    _onMapContainerMouseMove: function (event: MouseEvent) {
        let capturesPointer = this.getLayerAt(this.mouseEventToLayerPoint(event)) !== null;

        // Leaflet's own hover check is throttled, and the canvas gets no further mouse event once it
        // stops taking them, so the enemy just left would keep its tooltip and the pointer cursor.
        if (!capturesPointer && this._capturesPointer && event.target === this._container) {
            this._handleMouseOut(event);
        }

        let entered = capturesPointer && !this._capturesPointer;
        this._setCapturesPointer(capturesPointer);

        // The move that reaches an enemy went to whatever lies underneath, so hover it from here
        if (entered && this._isBelowCanvas(event.target)) {
            this._mouseHoverThrottled = false;
            this._handleMouseHover(this._toCanvasEvent(event), this.mouseEventToLayerPoint(event));
        }
    },

    /**
     * A tap, or a click without a mouse move onto the enemy first, reaches the layer underneath the
     * canvas: hand it to the enemy instead.
     * @private
     */
    _onMapContainerClick: function (event: MouseEvent) {
        if (event.target === this._container || !this._isBelowCanvas(event.target) ||
            this.getLayerAt(this.mouseEventToLayerPoint(event)) === null) {
            return;
        }

        event.stopPropagation();
        this._onClick(this._toCanvasEvent(event));
    },

    /**
     * @returns Whether the element is drawn underneath the enemy canvas, rather than on top of it or outside the map.
     * @private
     */
    _isBelowCanvas: function (element: EventTarget): boolean {
        let mapPane = this._map.getPane('mapPane');
        let container = this._map.getContainer();

        if (element === container || element === mapPane) {
            return true;
        }

        let child: Node | null = element as Node;
        while (child && child.parentNode !== mapPane) {
            if (child === container) {
                return false;
            }
            child = child.parentNode;
        }

        return !!child && child !== this.getPane() &&
            (parseInt(getComputedStyle(child as Element).zIndex, 10) || 0) < (parseInt(getComputedStyle(this.getPane()).zIndex, 10) || 0);
    },

    /**
     * The event as Leaflet would get it had the canvas been its target.
     * @private
     */
    _toCanvasEvent: function (event: MouseEvent): object {
        return {
            type: event.type,
            target: this._container,
            relatedTarget: null,
            clientX: event.clientX,
            clientY: event.clientY,
            button: event.button,
            shiftKey: event.shiftKey,
            ctrlKey: event.ctrlKey,
            altKey: event.altKey,
            metaKey: event.metaKey,
            preventDefault: function () {
                event.preventDefault();
            },
            stopPropagation: function () {
                event.stopPropagation();
            },
        };
    },

    /**
     * @private
     */
    _invalidateContainerRect: function () {
        this._containerRect = null;
    },

    /**
     * @private
     */
    _setCapturesPointer: function (capturesPointer: boolean) {
        if (this._capturesPointer !== capturesPointer) {
            this._capturesPointer = capturesPointer;
            this._container.style.pointerEvents = capturesPointer ? 'auto' : 'none';
        }
    },
});

/**
 * Holds enemy markers exactly like an L.LayerGroup - so hasLayer(), visibility and every existing
 * caller keep working on the markers - but puts each marker's EnemyPath on the map instead of the
 * marker itself, so no enemy DOM is created - except for a marker promote()d to the DOM, which is
 * on the map in place of its path until it is demote()d again.
 */
export let EnemyCanvasLayerGroup = L.LayerGroup.extend({
    initialize: function (layers: L.Layer[], options: {resolvePath: (marker: L.Marker) => EnemyPath}) {
        this._resolvePath = options.resolvePath;
        this._promotedLayerIds = {};
        L.LayerGroup.prototype.initialize.call(this, layers, options as L.LayerOptions);
    },

    addLayer: function (layer: L.Layer) {
        let id = this.getLayerId(layer);
        this._layers[id] = layer;

        if (this._map) {
            this._map.addLayer(this._getRenderedLayer(layer));
        }

        return this;
    },

    removeLayer: function (layer: L.Layer | number) {
        let id = (layer as number) in this._layers ? layer : this.getLayerId(layer);

        if (this._map && this._layers[id]) {
            this._map.removeLayer(this._getRenderedLayer(this._layers[id]));
        }

        delete this._layers[id];
        delete this._promotedLayerIds[id];

        return this;
    },

    /**
     * Puts the marker itself on the map in place of its path, until demote() is called.
     * @returns False when the marker is not in this group or already promoted.
     */
    promote: function (layer: L.Marker): boolean {
        let id = this.getLayerId(layer);
        if (!this._layers[id] || this._promotedLayerIds[id] === true) {
            return false;
        }

        let path = this._getRenderedLayer(layer);
        this._promotedLayerIds[id] = true;

        if (this._map && this._map.hasLayer(path)) {
            this._map.removeLayer(path);
            this._map.addLayer(layer);
        }

        return true;
    },

    /**
     * Swaps a promoted marker back for its path.
     * @returns False when the marker was not promoted.
     */
    demote: function (layer: L.Marker): boolean {
        let id = this.getLayerId(layer);
        if (this._promotedLayerIds[id] !== true) {
            return false;
        }

        delete this._promotedLayerIds[id];

        if (this._map && this._map.hasLayer(layer)) {
            this._map.removeLayer(layer);
            this._map.addLayer(this._getRenderedLayer(layer));
        }

        return true;
    },

    isPromoted: function (layer: L.Marker): boolean {
        return this._promotedLayerIds[this.getLayerId(layer)] === true;
    },

    onAdd: function (map: L.Map) {
        this.eachLayer(function (this: any, layer: L.Layer) {
            map.addLayer(this._getRenderedLayer(layer));
        }, this);
    },

    onRemove: function (map: L.Map) {
        this.eachLayer(function (this: any, layer: L.Layer) {
            map.removeLayer(this._getRenderedLayer(layer));
        }, this);
    },

    /**
     * @private
     */
    _getRenderedLayer: function (layer: L.Layer): L.Layer {
        if (!(layer instanceof L.Marker) || this._promotedLayerIds[this.getLayerId(layer)] === true) {
            return layer;
        }

        return this._resolvePath(layer);
    },
});
