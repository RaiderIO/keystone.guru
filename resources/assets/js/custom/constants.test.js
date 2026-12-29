// Global stubs ($, L, lang, getState) are provided by the shared Vitest setup
// file (resources/assets/js/test/setup.js), so constants.ts can be imported
// directly. The key-scaling helpers below are pure: they only read the static
// `c.gameData` factors and the affix constants.
import {c, cookieDefaultAttributes, setCookieDefaultAttributes, polygonDefaultFillOpacity, polylineDefaultColor, polylineDefaultWeight, AFFIX_FORTIFIED, AFFIX_TYRANNICAL, AFFIX_THUNDERING, AFFIX_XALATATHS_GUILE} from './constants.ts';

/**
 * Makes colorutil's randomColor() hand out these colors, in order: it builds each one from three Math.random() bytes.
 * @param {string[]} colors
 * @returns {import('vitest').MockInstance} The Math.random spy, called three times per color.
 */
function stubRandomColors(colors) {
    const bytes = colors.flatMap(color => [1, 3, 5].map(index => parseInt(color.slice(index, index + 2), 16)));

    return vi.spyOn(Math, 'random').mockImplementation(() => (bytes.shift() + 0.5) / 256);
}

describe('setCookieDefaultAttributes', () => {
    it('setCookieDefaultAttributes_givenAttributes_updatesTheSharedDefaultsObjectInPlace', () => {
        // Arrange
        const shared = cookieDefaultAttributes;

        // Act
        setCookieDefaultAttributes({path: '/', secure: true});

        // Assert
        expect(cookieDefaultAttributes).toBe(shared);
        expect(shared).toEqual({path: '/', secure: true});
    });
});

describe('c.map.enemy.getKeyScalingFactor', () => {
    it('returns 1 at the lowest key level with no affixes', () => {
        expect(c.map.enemy.getKeyScalingFactor(1, [])).toBe(1);
    });

    it('compounds the base scaling factor per key level', () => {
        expect(c.map.enemy.getKeyScalingFactor(2, [])).toBe(1.1);
        expect(c.map.enemy.getKeyScalingFactor(10, [])).toBe(2.36);
    });

    it('applies the fortified and tyrannical multipliers', () => {
        expect(c.map.enemy.getKeyScalingFactor(1, [AFFIX_FORTIFIED])).toBe(1.2);
        expect(c.map.enemy.getKeyScalingFactor(1, [AFFIX_TYRANNICAL])).toBe(1.3);
        expect(c.map.enemy.getKeyScalingFactor(1, [AFFIX_THUNDERING])).toBe(1.05);
    });

    it('only applies Xalatath\'s Guile from key level 12 upwards', () => {
        expect(c.map.enemy.getKeyScalingFactor(11, [AFFIX_XALATATHS_GUILE])).toBe(2.59);
        expect(c.map.enemy.getKeyScalingFactor(12, [AFFIX_XALATATHS_GUILE])).toBe(3.71);
    });

    it('returns 1 for a weird, sub-minimum key level', () => {
        expect(c.map.enemy.getKeyScalingFactor(0, [])).toBe(1);
    });
});

describe('c.map.enemy.calculateHealthForKey / calculateBaseHealthForKey', () => {
    it('scales base health up for a higher key', () => {
        expect(c.map.enemy.calculateHealthForKey(100, 2, [])).toBe(110);
    });

    it('recovers the base health by scaling back down', () => {
        expect(c.map.enemy.calculateBaseHealthForKey(110, 2, [])).toBe(100);
    });

    it('round-trips base health through scaling with affixes', () => {
        const base = 1000;
        const scaled = c.map.enemy.calculateHealthForKey(base, 5, [AFFIX_FORTIFIED]);
        expect(c.map.enemy.calculateBaseHealthForKey(scaled, 5, [AFFIX_FORTIFIED])).toBe(base);
    });

    it('leaves health unchanged at the lowest key level', () => {
        expect(c.map.enemy.calculateHealthForKey(12345, 1, [])).toBe(12345);
    });
});

describe('polylineDefaultColor', () => {
    afterEach(() => {
        delete global.Cookies;
    });

    it('returns the stored cookie color when one is set', () => {
        global.Cookies = {get: () => '#abcdef'};
        expect(polylineDefaultColor()).toBe('#abcdef');
    });

    it('drops the transparency of a translucent color, which the server refuses for a line', () => {
        global.Cookies = {get: () => '#abcdef80'};
        expect(polylineDefaultColor()).toBe('#abcdef');
    });

    it('falls back to a random color when the cookie is the string "null"', () => {
        global.Cookies = {get: () => 'null'};
        stubRandomColors(['#123456']);
        expect(polylineDefaultColor()).toBe('#123456');
    });

    it('falls back to a random color when the cookie reader answers null', () => {
        // js-cookie 3 answers undefined for a missing cookie, not null; this pins the null comparison only
        global.Cookies = {get: () => null};
        stubRandomColors(['#123456']);
        expect(polylineDefaultColor()).toBe('#123456');
    });

    it('falls back to a random color when the cookie is not set', () => {
        // Arrange
        global.Cookies = require('js-cookie');
        global.Cookies.remove('polyline_default_color');
        stubRandomColors(['#123456']);

        // Act
        const color = polylineDefaultColor();

        // Assert
        expect(global.Cookies.get('polyline_default_color')).toBeUndefined();
        expect(color).toBe('#123456');
    });
});

describe('polylineDefaultWeight', () => {
    const originalCookies = global.Cookies;

    afterEach(() => {
        global.Cookies = originalCookies;
    });

    it.each([
        ['1', 1],
        ['5', 5],
        ['0', 1],
        ['12', 5],
        ['wide', 3],
        [undefined, 3],
    ])('polylineDefaultWeight_givenCookie%s_returns%i', (cookie, expected) => {
        // Arrange
        global.Cookies = {get: (name) => (name === 'polyline_default_weight' ? cookie : undefined)};

        // Act, Assert
        expect(polylineDefaultWeight()).toBe(expected);
    });
});

describe('polygonDefaultFillOpacity', () => {
    const originalCookies = global.Cookies;

    afterEach(() => {
        global.Cookies = originalCookies;
    });

    it.each([
        ['60', 60],
        ['0', 0],
        [undefined, 20],
        ['null', 20],
    ])('polygonDefaultFillOpacity_givenCookie%s_returns%i', (cookie, expected) => {
        // Arrange
        global.Cookies = {get: (name) => (name === 'polygon_default_fill_opacity' ? cookie : '99')};

        // Act, Assert
        expect(polygonDefaultFillOpacity()).toBe(expected);
    });
});

describe('c.map.killzone.polygonOptions.color', () => {
    it('returns a light color after a dark pull, skipping orange', () => {
        // Arrange
        const random = stubRandomColors(['#101010', '#ffa500', '#ffffff']);

        // Act
        const color = c.map.killzone.polygonOptions.color('#000000');

        // Assert
        expect(color).toBe('#ffffff');
        expect(random).toHaveBeenCalledTimes(3 * 3);
    });

    it('returns a dark color for the first pull, skipping brown', () => {
        // Arrange
        const random = stubRandomColors(['#ffffff', '#8b4513', '#000080']);

        // Act
        const color = c.map.killzone.polygonOptions.color(null);

        // Assert
        expect(color).toBe('#000080');
        expect(random).toHaveBeenCalledTimes(3 * 3);
    });

    it('returns a dark color for the first pull, skipping vermilion', () => {
        // Arrange
        const random = stubRandomColors(['#ff4000', '#000080']);

        // Act
        const color = c.map.killzone.polygonOptions.color(null);

        // Assert
        expect(color).toBe('#000080');
        expect(random).toHaveBeenCalledTimes(2 * 3);
    });
});
