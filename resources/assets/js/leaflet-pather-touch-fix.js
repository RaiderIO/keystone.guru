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
// themselves. Must run after leaflet-pather has been required.
// leaflet-pather-touch-fix.test.js goes red once Pather stops needing this.
// ---------------------------------------------------------------------------

/**
 * Makes Pather consume touches itself instead of re-firing them on the map.
 *
 * @param {Object} leaflet The leaflet module (`require('leaflet')`), with leaflet-pather installed on it.
 * @returns {void}
 */
function applyLeafletPatherTouchFix(leaflet) {
    const originalOnRemove = leaflet.Pather.prototype.onRemove;

    leaflet.Pather.include({
        attachEvents: function () {
            this.eventHandlers = {
                mouseDown:  this.events.mouseDown.bind(this),
                mouseMove:  this.events.mouseMove.bind(this),
                mouseUp:    this.events.mouseUp.bind(this),
                mouseLeave: this.events.mouseLeave.bind(this),
            };

            this.map.on('mousedown', this.eventHandlers.mouseDown);
            this.map.on('mousemove', this.eventHandlers.mouseMove);
            this.map.on('mouseup', this.eventHandlers.mouseUp);

            const container = this.map.getContainer();
            container.addEventListener('mouseleave', this.eventHandlers.mouseLeave);
            container.addEventListener('touchstart', this.eventHandlers.mouseDown);
            container.addEventListener('touchmove', this.eventHandlers.mouseMove);
            container.addEventListener('touchend', this.eventHandlers.mouseUp);
        },

        onRemove: function (map) {
            const container = this.map.getContainer();
            container.removeEventListener('touchstart', this.eventHandlers.mouseDown);
            container.removeEventListener('touchmove', this.eventHandlers.mouseMove);
            container.removeEventListener('touchend', this.eventHandlers.mouseUp);

            originalOnRemove.call(this, map);
        },
    });
}

module.exports = {applyLeafletPatherTouchFix};
