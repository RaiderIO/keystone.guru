// ---------------------------------------------------------------------------
// leaflet-pather touch fix
//
// leaflet-pather turns touches into mouse input by firing 'mousedown',
// 'mousemove' and 'mouseup' on the Leaflet map with the raw DOM TouchEvent as
// event data. Such an event has no latlng and no originalEvent, so every other
// listener on the map that reads them throws as soon as someone touches the map
// (leaflet-draw, the heatmap tooltip, ...). It also never removes those DOM
// listeners when Pather leaves the map.
//
// Hand the touches to Pather's own handlers only; they read touches[0]
// themselves. They know one finger only: during a pinch zoom they would draw
// along with touches[0], so a second finger drops the line. Must run after
// leaflet-pather has been required.
// leaflet-pather-touch-fix.test.js goes red once Pather stops needing this.
// ---------------------------------------------------------------------------

/**
 * Makes Pather consume touches itself instead of re-firing them on the map.
 *
 * @param leaflet The leaflet module (`require('leaflet')`), with leaflet-pather installed on it.
 */
export function applyLeafletPatherTouchFix(leaflet: typeof L): void {
    const originalOnRemove = (leaflet.Pather.prototype as any).onRemove;

    leaflet.Pather.include({
        attachEvents: function (this: any) {
            this.eventHandlers = {
                mouseDown:  this.events.mouseDown.bind(this),
                mouseMove:  this.events.mouseMove.bind(this),
                mouseUp:    this.events.mouseUp.bind(this),
                mouseLeave: this.events.mouseLeave.bind(this),
            };

            this.map.on('mousedown', this.eventHandlers.mouseDown);
            this.map.on('mousemove', this.eventHandlers.mouseMove);
            this.map.on('mouseup', this.eventHandlers.mouseUp);

            const container: HTMLElement = this.map.getContainer();
            container.addEventListener('mouseleave', this.eventHandlers.mouseLeave);

            this.touchHandlers = {
                // Dropping the line also ignores the fingers left on the map: only a touchstart begins a new one
                touchstart: (event: TouchEvent) => event.touches.length > 1
                    ? this.eventHandlers.mouseLeave()
                    : this.eventHandlers.mouseDown(event),
                touchmove: this.eventHandlers.mouseMove,
                touchend: this.eventHandlers.mouseUp,
                touchcancel: this.eventHandlers.mouseLeave,
            };
            for (const type in this.touchHandlers) {
                container.addEventListener(type, this.touchHandlers[type]);
            }
        },

        onRemove: function (this: any, map: L.Map) {
            const container: HTMLElement = this.map.getContainer();
            for (const type in this.touchHandlers) {
                container.removeEventListener(type, this.touchHandlers[type]);
            }

            originalOnRemove.call(this, map);
        },
    });
}
