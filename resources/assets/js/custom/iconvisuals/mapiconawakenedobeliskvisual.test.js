// ---------------------------------------------------------------------------
// MapIconAwakenedObeliskVisual binds the click that starts placing the gateway of an Awakened obelisk. Follows the
// global-script recipe from killzone.test.js: stub the base class and the map state, require the source.
// ---------------------------------------------------------------------------

global.IconVisual = class IconVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};
global.AddAwakenedObeliskGatewayMapState = class AddAwakenedObeliskGatewayMapState {
    constructor(map, sourceMapObject) {
        this.map = map;
        this.sourceMapObject = sourceMapObject;
    }
};

const {MapIconAwakenedObeliskVisual} = require('./mapiconawakenedobeliskvisual');

/**
 * @param mapState {Object|null}
 * @returns {{visual: MapIconAwakenedObeliskVisual, layer: Object, map: Object}}
 */
function buildVisual(mapState) {
    const layer = {handlers: {}, on: vi.fn((event, handler) => (layer.handlers[event] = handler))};
    const map = {getMapState: () => mapState, setMapState: vi.fn()};
    const owner = {getVisualLayer: () => layer};

    return {visual: new MapIconAwakenedObeliskVisual(map, owner), layer, map};
}

describe('MapIconAwakenedObeliskVisual.bindGatewayClick', () => {
    it('bindGatewayClick_givenAClickWithoutAMapState_startsPlacingTheGateway', () => {
        // Arrange
        const {visual, layer, map} = buildVisual(null);
        visual.bindGatewayClick();

        // Act
        layer.handlers.click();

        // Assert
        expect(map.setMapState).toHaveBeenCalledTimes(1);
        const mapState = map.setMapState.mock.calls[0][0];
        expect(mapState).toBeInstanceOf(AddAwakenedObeliskGatewayMapState);
        expect(mapState.map).toBe(map);
        expect(mapState.sourceMapObject).toBe(visual.owner);
    });

    it('bindGatewayClick_givenAClickDuringAnotherMapState_leavesThatMapState', () => {
        // Arrange
        const {visual, layer, map} = buildVisual({});
        visual.bindGatewayClick();

        // Act
        layer.handlers.click();

        // Assert
        expect(map.setMapState).not.toHaveBeenCalled();
    });
});
