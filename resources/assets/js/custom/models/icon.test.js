const {signalsOf} = require('../../test/signals');
// ---------------------------------------------------------------------------
// Icon holds a map icon's state and hands its drawing to an IconVisual; these tests pin what it tells the visual.
// Follows the global-script recipe from killzone.test.js: stub the base class, require the source.
// ---------------------------------------------------------------------------

global.VersionableMapObject = class VersionableMapObject {
    static SIGNALS = signalsOf('VersionableMapObject');
};
global.IconVisual = class IconVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};

const {Icon} = require('./icon');

/**
 * @param {String|null} comment
 * @param {String|null} mapIconTypeName Null for no map icon type at all
 * @returns {Icon}
 */
function buildIcon(comment, mapIconTypeName) {
    const icon = Object.create(Icon.prototype);
    icon.comment = comment;
    icon.map_icon_type = mapIconTypeName === null ? null : {name: mapIconTypeName};
    icon.unbindTooltip = vi.fn();
    icon.visual = {bindTooltip: vi.fn(), refresh: vi.fn()};

    return icon;
}

describe('Icon.getVisualTooltipText', () => {
    beforeEach(() => {
        global.lang = {get: vi.fn((key) => `translated ${key}`)};
    });

    it('getVisualTooltipText_givenComment_returnsTheTranslatedComment', () => {
        // Arrange
        const icon = buildIcon('Skip this pack', 'Comment');

        // Act
        const text = icon.getVisualTooltipText();

        // Assert
        expect(text).toBe('translated Skip this pack');
    });

    it('getVisualTooltipText_givenNoCommentButANamedType_returnsTheTranslatedTypeName', () => {
        // Arrange
        const icon = buildIcon(null, 'map_icon_types.door');

        // Act
        const text = icon.getVisualTooltipText();

        // Assert
        expect(text).toBe('translated map_icon_types.door');
    });

    it('getVisualTooltipText_givenNoCommentAndAnUnnamedType_returnsNull', () => {
        // Arrange
        const icon = buildIcon('', '');

        // Act
        const text = icon.getVisualTooltipText();

        // Assert
        expect(text).toBeNull();
        expect(lang.get).not.toHaveBeenCalled();
    });
});

describe('Icon.bindTooltip', () => {
    it('bindTooltip_givenIcon_unbindsTheOldTooltipBeforeTheVisualBindsTheNewOne', () => {
        // Arrange
        const icon = buildIcon('Skip this pack', 'Comment');
        const calls = [];
        icon.unbindTooltip = () => calls.push('unbind');
        icon.visual.bindTooltip = () => calls.push('bind');

        // Act
        icon.bindTooltip();

        // Assert
        expect(calls).toEqual(['unbind', 'bind']);
    });
});

describe('Icon._refreshVisual', () => {
    it('refreshVisual_givenIcon_refreshesTheVisual', () => {
        // Arrange
        const icon = buildIcon(null, 'Comment');

        // Act
        icon._refreshVisual();

        // Assert
        expect(icon.visual.refresh).toHaveBeenCalledTimes(1);
    });
});

describe('Icon._createVisual', () => {
    it('createVisual_givenAMap_returnsAnIconVisualOwnedByTheIcon', () => {
        // Arrange
        const icon = buildIcon(null, null);
        const map = {};

        // Act
        const visual = icon._createVisual(map);

        // Assert
        expect(visual).toBeInstanceOf(IconVisual);
        expect(visual.owner).toBe(icon);
        expect(visual.map).toBe(map);
    });
});
