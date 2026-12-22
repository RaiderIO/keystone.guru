import {MapIconAwakenedObeliskVisual} from '../iconvisuals/mapiconawakenedobeliskvisual.ts';
import {MapIcon} from './mapicon.ts';
import {MapIconAwakenedObelisk} from './mapiconawakenedobelisk.ts';

let originalGetState;

beforeEach(() => {
    originalGetState = global.getState;
    // The inherited tooltip and visual refresh need a fully built icon; these tests cover the obelisk's own branch
    vi.spyOn(MapIcon.prototype, '_onObjectChanged').mockImplementation(() => {});
});

afterEach(() => {
    global.getState = originalGetState;
});

/**
 * @param {Boolean} isMapAdmin
 * @param {Boolean} edit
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
