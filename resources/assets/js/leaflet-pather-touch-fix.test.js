// ---------------------------------------------------------------------------
// leaflet-pather re-fires touches on the Leaflet map as mouse events without
// coordinates, which breaks every other mouse listener on the map. The first
// test is the control: it proves stock Pather really does it, so a Pather
// version that fixes it turns that test red.
// ---------------------------------------------------------------------------

const {applyLeafletPatherTouchFix} = require('./leaflet-pather-touch-fix');

/**
 * A fresh, unpatched leaflet module with leaflet-pather installed on it. Pather mutates leaflet's own object, so every
 * test needs its own copy - hence the require-cache reset.
 *
 * @returns {Object}
 */
function loadLeafletWithPather() {
    delete require.cache[require.resolve('leaflet')];
    delete require.cache[require.resolve('leaflet-pather')];

    const leaflet = require('leaflet');
    window.L = leaflet;
    window.d3 = require('d3');
    require('leaflet-pather');

    return leaflet;
}

/**
 * @param {Object} leaflet
 * @returns {{map: Object, pather: Object, mouseEvents: Object[]}} mouseEvents collects every mouse event the map fires.
 */
function createMapWithPather(leaflet) {
    const container = document.createElement('div');
    Object.defineProperty(container, 'clientWidth', {value: 800});
    Object.defineProperty(container, 'clientHeight', {value: 600});
    document.body.appendChild(container);

    const map = leaflet.map(container, {center: [0, 0], zoom: 1, zoomControl: false, attributionControl: false});
    const pather = new leaflet.Pather({mode: leaflet.Pather.MODE.CREATE});
    map.addLayer(pather);

    const mouseEvents = [];
    map.on('mousedown mousemove mouseup', (event) => mouseEvents.push(event));

    return {map, pather, mouseEvents};
}

/**
 * @param {Object} map
 * @param {string} type
 * @param {{clientX: number, clientY: number}[]} touches
 * @returns {void}
 */
function touch(map, type, touches) {
    map.getContainer().dispatchEvent(Object.assign(new Event(type), {touches}));
}

/**
 * @param {Object} map
 * @returns {void}
 */
function dragOneFinger(map) {
    touch(map, 'touchstart', [{clientX: 10, clientY: 10}]);
    touch(map, 'touchmove', [{clientX: 60, clientY: 80}]);
    touch(map, 'touchmove', [{clientX: 200, clientY: 90}]);
    touch(map, 'touchend', []);
}

describe('leaflet-pather touch handling', () => {
    test('touchMap_givenStockPather_firesMouseEventsWithoutCoordinates', () => {
        const {map, mouseEvents} = createMapWithPather(loadLeafletWithPather());

        touch(map, 'touchmove', [{clientX: 60, clientY: 80}]);

        expect(mouseEvents.map((event) => event.type)).toEqual(['mousemove']);
        expect(mouseEvents[0].latlng).toBeUndefined();
        expect(mouseEvents[0].originalEvent).toBeUndefined();
    });

    test('touchMap_givenTheFix_drawsAPathWithoutFiringMouseEventsOnTheMap', () => {
        const leaflet = loadLeafletWithPather();
        applyLeafletPatherTouchFix(leaflet);
        const {map, pather, mouseEvents} = createMapWithPather(leaflet);
        const created = vi.fn();
        pather.on('created', created);

        dragOneFinger(map);

        expect(created).toHaveBeenCalledTimes(1);
        expect(created.mock.calls[0][0].latLngs.length).toBeGreaterThan(1);
        expect(mouseEvents).toEqual([]);
    });

    test('touchMap_givenTheFixAndPatherRemovedFromTheMap_drawsNothing', () => {
        const leaflet = loadLeafletWithPather();
        applyLeafletPatherTouchFix(leaflet);
        const {map, pather} = createMapWithPather(leaflet);
        const created = vi.fn();
        pather.on('created', created);
        map.removeLayer(pather);

        dragOneFinger(map);

        expect(created).not.toHaveBeenCalled();
    });
});
