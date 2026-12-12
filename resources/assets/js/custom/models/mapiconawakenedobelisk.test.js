// Follows the global-script recipe from killzone.test.js: stub the collaborators the class body
// touches at LOAD time, then require the source.

global.MapIcon = class MapIcon {
    _onObjectChanged() {
    }
};
global.MapIconAwakenedObeliskVisual = class MapIconAwakenedObeliskVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};

const {MapIconAwakenedObelisk} = require('./mapiconawakenedobelisk');

/**
 * @param isMapAdmin {Boolean}
 * @param edit {Boolean}
 * @returns {MapIconAwakenedObelisk}
 */
function buildObelisk(isMapAdmin, edit) {
    global.getState = () => ({isMapAdmin: () => isMapAdmin});
    const obelisk = Object.create(MapIconAwakenedObelisk.prototype);
    obelisk.map = {options: {edit: edit}};
    obelisk.visual = {bindGatewayClick: vi.fn()};

    return obelisk;
}

describe('MapIconAwakenedObelisk._createVisual', () => {
    it('createVisual_givenAMap_returnsAnObeliskVisualOwnedByTheObelisk', () => {
        // Arrange
        const obelisk = buildObelisk(false, true);
        const map = {};

        // Act
        const visual = obelisk._createVisual(map);

        // Assert
        expect(visual).toBeInstanceOf(MapIconAwakenedObeliskVisual);
        expect(visual.owner).toBe(obelisk);
    });
});

describe('MapIconAwakenedObelisk._onObjectChanged', () => {
    test.each([
        ['OnARouteEditPage_bindsTheGatewayClick', false, true, 1],
        ['InTheMappingEditor_bindsNothing', true, true, 0],
        ['OnAViewPage_bindsNothing', false, false, 0],
    ])('onObjectChanged_given%s', (label, isMapAdmin, edit, expectedBinds) => {
        // Arrange
        const obelisk = buildObelisk(isMapAdmin, edit);

        // Act
        obelisk._onObjectChanged();

        // Assert
        expect(obelisk.visual.bindGatewayClick).toHaveBeenCalledTimes(expectedBinds);
    });
});
