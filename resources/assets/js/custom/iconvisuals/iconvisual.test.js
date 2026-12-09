// ---------------------------------------------------------------------------
// IconVisual draws an icon's marker image and tooltip from what its owner tells it. Follows the global-script
// recipe from killzone.test.js: Leaflet and the map states are recording stand-ins, the owner and map are
// hand-rolled fakes.
// ---------------------------------------------------------------------------

global.L = {
    divIcon: (options) => ({divIcon: options}),
    Marker: {extend: (options) => options},
};
global.EditMapState = class EditMapState {
};
global.DeleteMapState = class DeleteMapState {
};
global.MDTEnemySelection = class MDTEnemySelection {
};
global.EnemyPatrolEnemySelection = class EnemyPatrolEnemySelection {
};
global.c = {map: {sanitizeText: (text) => text}};
global.$.extend = Object.assign;
// Just enough of jQuery('<div/>', {class}).html(text)[0] for the wrapped tooltip
global.jQuery = (tag, attributes) => ({
    html: (html) => [{outerHTML: `<div class="${attributes.class}">${html}</div>`}],
});

const iconVisualModule = require('./iconvisual');
const {IconVisual} = iconVisualModule;
const {LeafletIconUnknown, LeafletIconUnknownEditMode, LeafletIconUnknownDeleteMode} = iconVisualModule;

/**
 * @param ownerOverrides {Object}
 * @param mapState {Object|null}
 * @returns {IconVisual}
 */
function buildVisual(ownerOverrides = {}, mapState = null) {
    const layer = {
        getIcon: vi.fn(() => ({})),
        setIcon: vi.fn(),
        bindTooltip: vi.fn(),
    };
    const owner = Object.assign({
        getVisualLayer: () => layer,
        getVisualMapIconType: () => null,
        getVisualTooltipText: () => 'A comment',
        getTooltipOptions: () => ({permanent: true}),
        isVisible: () => true,
        isEditable: () => true,
        isDeletable: () => true,
        bindTooltip: vi.fn(),
    }, ownerOverrides);
    const map = {getMapState: () => mapState};

    return new IconVisual(map, owner);
}

describe('IconVisual.refresh', () => {
    // Without a map icon type the icon is one of three fixed unknown icons, which tells the edit and delete flags apart
    beforeEach(() => {
        vi.spyOn(console, 'warn').mockImplementation(() => {});
    });

    it('refresh_givenVisibleIconOutsideEditMode_setsThePlainIconAndRebindsTheTooltip', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledWith(LeafletIconUnknown);
        expect(visual.owner.bindTooltip).toHaveBeenCalledTimes(1);
    });

    it('refresh_givenEditMapStateAndEditableIcon_setsTheEditIcon', () => {
        // Arrange
        const visual = buildVisual({}, new EditMapState());

        // Act
        visual.refresh();

        // Assert
        expect(visual.owner.getVisualLayer().setIcon).toHaveBeenCalledWith(LeafletIconUnknownEditMode);
    });

    it('refresh_givenEditMapStateAndIconNotEditable_setsThePlainIcon', () => {
        // Arrange
        const visual = buildVisual({isEditable: () => false}, new EditMapState());

        // Act
        visual.refresh();

        // Assert
        expect(visual.owner.getVisualLayer().setIcon).toHaveBeenCalledWith(LeafletIconUnknown);
    });

    it('refresh_givenEnemyPatrolEnemySelection_setsTheEditIcon', () => {
        // Arrange
        const visual = buildVisual({isEditable: () => false}, new EnemyPatrolEnemySelection());

        // Act
        visual.refresh();

        // Assert
        expect(visual.owner.getVisualLayer().setIcon).toHaveBeenCalledWith(LeafletIconUnknownEditMode);
    });

    it('refresh_givenDeleteMapStateAndDeletableIcon_setsTheDeleteIcon', () => {
        // Arrange
        const visual = buildVisual({}, new DeleteMapState());

        // Act
        visual.refresh();

        // Assert
        expect(visual.owner.getVisualLayer().setIcon).toHaveBeenCalledWith(LeafletIconUnknownDeleteMode);
    });

    it('refresh_givenHiddenIconWithAKnownImage_leavesTheMarkerAlone', () => {
        // Arrange
        const visual = buildVisual({isVisible: () => false});
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).not.toHaveBeenCalled();
        expect(visual.owner.bindTooltip).not.toHaveBeenCalled();
    });

    it('refresh_givenHiddenIconStillShowingTheUnknownImage_setsTheIcon', () => {
        // Arrange
        const visual = buildVisual({isVisible: () => false});
        const layer = visual.owner.getVisualLayer();
        layer.getIcon = () => LeafletIconUnknown;

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledWith(LeafletIconUnknown);
    });
});

describe('IconVisual.bindTooltip', () => {
    it('bindTooltip_givenShortText_bindsItAboveTheMarkerWithTheOptionsOfTheOwner', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.bindTooltip();

        // Assert
        expect(layer.bindTooltip).toHaveBeenCalledWith('A comment', {direction: 'top', permanent: true});
    });

    it('bindTooltip_givenTextLongerThan75Characters_wrapsIt', () => {
        // Arrange
        const text = 'x'.repeat(76);
        const visual = buildVisual({getVisualTooltipText: () => text});
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.bindTooltip();

        // Assert
        expect(layer.bindTooltip).toHaveBeenCalledWith(
            `<div class="map_map_icon_comment_tooltip">${text}</div>`,
            {direction: 'top', permanent: true}
        );
    });

    it('bindTooltip_givenEmptyText_bindsNothing', () => {
        // Arrange
        const visual = buildVisual({getVisualTooltipText: () => ''});
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.bindTooltip();

        // Assert
        expect(layer.bindTooltip).not.toHaveBeenCalled();
    });

    it('bindTooltip_givenNoText_bindsNothing', () => {
        // Arrange
        const visual = buildVisual({getVisualTooltipText: () => null});
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.bindTooltip();

        // Assert
        expect(layer.bindTooltip).not.toHaveBeenCalled();
    });
});
