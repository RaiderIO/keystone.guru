// ---------------------------------------------------------------------------
// DungeonStartVisual draws a dungeon start's icon and tooltip and hands its click to the start. Follows the
// global-script recipe from killzone.test.js: Leaflet, Handlebars and the map states are recording stand-ins, the
// owner and map are hand-rolled fakes.
// ---------------------------------------------------------------------------

global.L = {
    divIcon: function (options) {
        return {options};
    },
    Marker: {extend: (options) => options},
};
global.EditMapState = class EditMapState {
};
global.DeleteMapState = class DeleteMapState {
};
global.c = {
    map: {
        mapicon: {calculateSize: (value) => value * 2},
        sanitizeText: (text) => `sanitized(${text})`,
    },
};
global.Handlebars = {templates: {map_map_icon_visual_template: (data) => data}};

const {DungeonStartVisual} = require('./dungeonstartvisual');

/**
 * @param mapState {Object|null}
 * @param ownerOverrides {Object}
 * @returns {DungeonStartVisual}
 */
function buildVisual(mapState = null, ownerOverrides = {}) {
    const layer = {
        handlers: {},
        on(event, handler) {
            this.handlers[event] = handler;

            return this;
        },
        setIcon: vi.fn(),
        bindTooltip: vi.fn(),
    };
    const owner = Object.assign({
        getVisualLayer: () => layer,
        getVisualIconKey: () => 'dungeon_start',
        isEditable: () => true,
        isDeletable: () => true,
        bindTooltip: vi.fn(),
        navigate: vi.fn(),
    }, ownerOverrides);
    const map = {options: {assetsBaseUrl: 'https://assets'}, getMapState: () => mapState};

    return new DungeonStartVisual(map, owner);
}

describe('DungeonStartVisual.createIcon', () => {
    it('createIcon_givenNoMapState_drawsTheOwnersIconAtItsScaledSize', () => {
        // Arrange
        const visual = buildVisual(null, {getVisualIconKey: () => 'raid_start'});

        // Act
        const icon = visual.createIcon();

        // Assert
        expect(icon.options).toEqual({
            html: {
                key: 'raid_start',
                icon_url: 'https://assets/images/mapicon/raid_start.png',
                selectedclass: '',
                outer_width: 48,
                outer_height: 48,
                inner_width: 48,
                inner_height: 48,
            },
            iconSize: [48, 48],
            tooltipAnchor: [0, -24],
            popupAnchor: [0, -24],
            className: 'map_icon map_icon_dungeon_start',
        });
    });

    it('createIcon_givenEditModeOnAnEditableStart_highlightsItWithAMargin', () => {
        // Arrange
        const visual = buildVisual(new EditMapState());

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.selectedclass).toBe(' leaflet-edit-marker-selected');
        expect(html.outer_width).toBe(56);
        expect(html.inner_width).toBe(48);
    });

    it('createIcon_givenEditModeOnANonEditableStart_doesNotHighlightIt', () => {
        // Arrange
        const visual = buildVisual(new EditMapState(), {isEditable: () => false});

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.selectedclass).toBe('');
        expect(html.outer_width).toBe(48);
    });

    it('createIcon_givenDeleteModeOnADeletableStart_highlightsItForDeletion', () => {
        // Arrange
        const visual = buildVisual(new DeleteMapState());

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.selectedclass).toBe(' leaflet-edit-marker-selected delete');
        expect(html.outer_height).toBe(56);
    });

    it('createIcon_givenDeleteModeOnANonDeletableStart_doesNotHighlightIt', () => {
        // Arrange
        const visual = buildVisual(new DeleteMapState(), {isDeletable: () => false});

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.selectedclass).toBe('');
    });
});

describe('DungeonStartVisual.refresh', () => {
    it('refresh_givenALayer_setsTheIconAndRebindsTheTooltip', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
        expect(layer.setIcon.mock.calls[0][0].options.className).toBe('map_icon map_icon_dungeon_start');
        expect(visual.owner.bindTooltip).toHaveBeenCalledTimes(1);
    });

    it('refresh_givenNoLayer_drawsNothing', () => {
        // Arrange
        const visual = buildVisual(null, {getVisualLayer: () => null});

        // Act + Assert
        expect(() => visual.refresh()).not.toThrow();
        expect(visual.owner.bindTooltip).not.toHaveBeenCalled();
    });
});

describe('DungeonStartVisual.bindTooltip', () => {
    it('bindTooltip_givenText_bindsItSanitizedAboveTheStart', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.bindTooltip('Go to <b>Deadmines</b>');

        // Assert
        expect(visual.owner.getVisualLayer().bindTooltip).toHaveBeenCalledWith('sanitized(Go to <b>Deadmines</b>)', {direction: 'top'});
    });
});

describe('DungeonStartVisual.bindInteractions', () => {
    it('bindInteractions_givenAClick_navigates', () => {
        // Arrange
        const visual = buildVisual();
        visual.bindInteractions();

        // Act
        visual.owner.getVisualLayer().handlers.click();

        // Assert
        expect(visual.owner.navigate).toHaveBeenCalledTimes(1);
    });
});
