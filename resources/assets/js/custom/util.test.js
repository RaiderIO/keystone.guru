// Global stubs ($, L, lang, getState) are provided by the shared Vitest setup
// file (resources/assets/js/test/setup.js), so util.js can be required directly.
import {convertToSlug, createOffsetPolygon, slugify, trimEnd, getFormattedPercentage, abbreviateNumber, isNumeric, isPolygonClockwise, getDistance, getDistanceSquared, getLatLngDistance, getLatLngDistanceSquared, rotateLatLng, getCenteroid, filterHTML, getQueryParams, isElementFullyVisible, getMapObjectGroup, getUserMousePositionMapObjectGroup, getEnemyPatrolMapObjectGroup, getEnemyMapObjectGroup, getEnemyPackMapObjectGroup, getEnemyForcesCheckpointMapObjectGroup, getPathMapObjectGroup, getDungeonFloorSwitchMarkerMapObjectGroup, getDungeonStartMapObjectGroup, getDungeonTransportMapObjectGroup, getBrushlineMapObjectGroup, getArrowMapObjectGroup, getMapIconMapObjectGroup, getKillZoneMapObjectGroup, getKillZonePathMapObjectGroup, getMountableAreaMapObjectGroup, getPlayerPositionMapObjectGroup, getFloorUnionMapObjectGroup, getFloorUnionAreaMapObjectGroup, getWalkGraphMapObjectGroup, getKillZones} from './util.js';
import * as MAP_OBJECT_GROUP_CONSTANTS from './constants.js';

// The real constants, so the accessor tests below assert against the values the site actually uses
// rather than values the test invented - a mis-paired constant has to fail.
const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

describe('convertToSlug', () => {
    it('converts spaced text to a lowercased, dashed slug', () => {
        expect(convertToSlug('This is a Text')).toBe('this-is-a-text');
    });

    it('strips punctuation and other non-word characters', () => {
        expect(convertToSlug('Hello, World!')).toBe('hello-world');
    });

    it('collapses multiple spaces into a single dash', () => {
        expect(convertToSlug('a    b')).toBe('a-b');
    });
});

describe('createOffsetPolygon', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    test('createOffsetPolygon_givenOffsetPolygonThrows_returnsTheVerticesWithoutAnOffset', () => {
        // Arrange
        vi.stubGlobal('offsetPolygon', () => {
            throw new Error('Degenerate polygon');
        });
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
        });

        // Act
        const result = createOffsetPolygon([{lat: -10, lng: 10}, {lat: -20, lng: 20}, {lat: -10, lng: 30}], 2, 5);

        // Assert
        expect(result).toEqual([[-10, 10], [-20, 20], [-10, 30]]);
        expect(consoleError).toHaveBeenCalledTimes(1);
    });
});

describe('slugify', () => {
    it('normalizes diacritics to ASCII', () => {
        expect(slugify('Crème Brûlée')).toBe('creme-brulee');
    });

    it('trims leading and trailing separators', () => {
        expect(slugify('  !Hello! ')).toBe('hello');
    });

    it('returns an empty string for null or undefined', () => {
        expect(slugify(null)).toBe('');
        expect(slugify(undefined)).toBe('');
    });
});

describe('trimEnd', () => {
    it('removes trailing occurrences of the character', () => {
        expect(trimEnd('path///', '/')).toBe('path');
    });

    it('leaves the string unchanged when there is no trailing character', () => {
        expect(trimEnd('path', '/')).toBe('path');
    });
});

describe('getFormattedPercentage', () => {
    it('rounds the percentage to one decimal', () => {
        expect(getFormattedPercentage(1, 3)).toBe(33.3);
    });

    it('returns zero when the max is zero', () => {
        expect(getFormattedPercentage(5, 0)).toBe(0);
    });
});

describe('abbreviateNumber', () => {
    it('abbreviateNumber_givenBelowAThousand_returnsTheNumberUnchanged', () => {
        expect(abbreviateNumber(0)).toBe('0');
        expect(abbreviateNumber(999)).toBe('999');
    });

    it('abbreviateNumber_givenThousands_returnsOneDecimalWithK', () => {
        expect(abbreviateNumber(1000)).toBe('1K');
        expect(abbreviateNumber(2140)).toBe('2.1K');
        expect(abbreviateNumber(50000)).toBe('50K');
    });

    it('abbreviateNumber_givenMillions_returnsOneDecimalWithM', () => {
        expect(abbreviateNumber(1000000)).toBe('1M');
        expect(abbreviateNumber(2340000)).toBe('2.3M');
    });

    it('abbreviateNumber_givenAHalfwayDecimal_roundsHalfUpLikeThePhpHelper', () => {
        expect(abbreviateNumber(1150)).toBe('1.2K');
        expect(abbreviateNumber(2150)).toBe('2.2K');
        expect(abbreviateNumber(1150000)).toBe('1.2M');
        expect(abbreviateNumber(999950)).toBe('1000K');
    });

    it('abbreviateNumber_givenNumericStringOrMissingValue_parsesIt', () => {
        expect(abbreviateNumber('12500')).toBe('12.5K');
        expect(abbreviateNumber(undefined)).toBe('0');
    });
});

describe('isNumeric', () => {
    it('returns true for numeric strings', () => {
        expect(isNumeric('42')).toBe(true);
        expect(isNumeric('3.14')).toBe(true);
    });

    it('returns false for non-numeric strings', () => {
        expect(isNumeric('abc')).toBe(false);
        expect(isNumeric(' ')).toBe(false);
    });

    it('returns false for non-string values', () => {
        expect(isNumeric(42)).toBe(false);
    });
});

describe('isPolygonClockwise', () => {
    it('returns true for clockwise points', () => {
        const points = [{x: 0, y: 0}, {x: 0, y: 1}, {x: 1, y: 1}, {x: 1, y: 0}];
        expect(isPolygonClockwise(points)).toBe(true);
    });

    it('returns false for counter-clockwise points', () => {
        const points = [{x: 0, y: 0}, {x: 1, y: 0}, {x: 1, y: 1}, {x: 0, y: 1}];
        expect(isPolygonClockwise(points)).toBe(false);
    });
});

describe('getDistance / getDistanceSquared', () => {
    it('returns the squared euclidean distance between two points', () => {
        expect(getDistanceSquared([0, 0], [3, 4])).toBe(25);
    });

    it('returns the euclidean distance between two points', () => {
        expect(getDistance([0, 0], [3, 4])).toBe(5);
    });
});

describe('slugify edge cases', () => {
    it('collapses runs of separators and symbols into a single dash', () => {
        expect(slugify('a---b___c   d')).toBe('a-b-c-d');
    });

    it('reduces a string of only symbols to an empty string', () => {
        expect(slugify('!!!@@@###')).toBe('');
    });

    it('strips combining marks left after normalization', () => {
        expect(slugify('Pokémon Go')).toBe('pokemon-go');
    });
});

describe('getLatLngDistance / getLatLngDistanceSquared', () => {
    it('returns the squared distance between two lat/lng points', () => {
        expect(getLatLngDistanceSquared({lat: 0, lng: 0}, {lat: 4, lng: 3})).toBe(25);
    });

    it('returns the distance between two lat/lng points', () => {
        expect(getLatLngDistance({lat: 0, lng: 0}, {lat: 4, lng: 3})).toBe(5);
    });

    it('returns zero for two identical points', () => {
        expect(getLatLngDistance({lat: 7, lng: -2}, {lat: 7, lng: -2})).toBe(0);
    });
});

describe('rotateLatLng', () => {
    it('rotates a point 90 degrees around the center', () => {
        const result = rotateLatLng({lat: 0, lng: 0}, {lat: 0, lng: 1}, 90);
        expect(result.lat).toBeCloseTo(1, 10);
        expect(result.lng).toBeCloseTo(0, 10);
    });

    it('returns the point unchanged for a zero degree rotation', () => {
        const latLng = {lat: 3, lng: 5};
        expect(rotateLatLng({lat: 0, lng: 0}, latLng, 0)).toBe(latLng);
        expect(latLng).toEqual({lat: 3, lng: 5});
    });

    it('returns the center itself when the point equals the center', () => {
        const result = rotateLatLng({lat: 2, lng: 2}, {lat: 2, lng: 2}, 123);
        expect(result.lat).toBeCloseTo(2, 10);
        expect(result.lng).toBeCloseTo(2, 10);
    });
});

describe('getCenteroid', () => {
    beforeEach(() => {
        global.L = {latLng: (lat, lng) => ({lat, lng})};
    });

    afterEach(() => {
        global.L = {};
    });

    it('returns the average of the provided lat/lng points', () => {
        const result = getCenteroid([[0, 0], [0, 4], [4, 4], [4, 0]]);
        expect(result.lat).toBeCloseTo(2, 10);
        expect(result.lng).toBeCloseTo(2, 10);
    });

    it('returns the point itself for a single-element list', () => {
        const result = getCenteroid([[10, -6]]);
        expect(result.lat).toBeCloseTo(10, 10);
        expect(result.lng).toBeCloseTo(-6, 10);
    });
});

describe('filterHTML', () => {
    const allowedTags = ['a', 'b', 'br'];
    const allowedDomains = ['keystone.guru'];

    it('keeps allowed tags and strips their attributes', () => {
        expect(filterHTML('<b class="x" onclick="alert(1)">bold</b><br>', allowedTags, allowedDomains))
            .toBe('<b>bold</b><br>');
    });

    it('replaces a disallowed tag with its escaped text', () => {
        expect(filterHTML('<i>&lt;b&gt;</i><img src="x" onerror="alert(1)">', allowedTags, allowedDomains))
            .toBe('&lt;b&gt;');
    });

    it('keeps an http(s) link to an allowed domain', () => {
        expect(filterHTML('<a href="https://keystone.guru/routes" target="_blank">link</a>', allowedTags, allowedDomains))
            .toBe('<a href="https://keystone.guru/routes">link</a>');
    });

    it('keeps a relative link, which resolves to the current site', () => {
        const origin = new URL(document.baseURI).hostname;

        expect(filterHTML('<a href="/routes">link</a>', allowedTags, [origin]))
            .toBe('<a href="/routes">link</a>');
    });

    it.each([
        ['a disallowed domain', 'https://example.com/'],
        ['a javascript: scheme', 'javascript:alert(1)'],
        ['a javascript: scheme carrying an allowed host', 'javascript://keystone.guru/%0aalert(1)'],
        ['a data: scheme', 'data:text/html,<script>alert(1)</script>'],
        ['a non-http scheme on an allowed domain', 'ftp://keystone.guru/'],
    ])('drops a link to %s but keeps its text', (_, href) => {
        expect(filterHTML(`<a href="${href}">link</a>`, allowedTags, allowedDomains)).toBe('link');
    });

    it('never parses the input into the live document', () => {
        const innerHtmlSetter = Object.getOwnPropertyDescriptor(Element.prototype, 'innerHTML').set;
        const liveDocumentWrites = [];
        vi.spyOn(Element.prototype, 'innerHTML', 'set').mockImplementation(function (value) {
            if (this.ownerDocument === document) {
                liveDocumentWrites.push(value);
            }
            innerHtmlSetter.call(this, value);
        });

        filterHTML('<img src="x" onerror="alert(1)">', allowedTags, allowedDomains);

        expect(liveDocumentWrites).toEqual([]);
    });
});

describe('getQueryParams', () => {
    const originalSearch = window.location.search;

    afterEach(() => {
        window.history.replaceState({}, '', `${window.location.pathname}${originalSearch}`);
    });

    it('parses the query string into a key/value object', () => {
        window.history.replaceState({}, '', '/?foo=bar&baz=42');
        expect(getQueryParams()).toEqual({foo: 'bar', baz: '42'});
    });

    it('url-decodes keys and values', () => {
        window.history.replaceState({}, '', '/?na%20me=he%26llo');
        expect(getQueryParams()).toEqual({'na me': 'he&llo'});
    });

    it('decodes a plus sign as a space', () => {
        window.history.replaceState({}, '', '/?name=hello+world');
        expect(getQueryParams()).toEqual({name: 'hello world'});
    });

    it('returns an empty object when there is no query string', () => {
        window.history.replaceState({}, '', '/');
        expect(getQueryParams()).toEqual({});
    });
});

describe('isElementFullyVisible', () => {
    const makeElement = (rect) => ({getBoundingClientRect: () => rect});

    it('returns true when the element is fully within the viewport', () => {
        let element = makeElement({top: 10, left: 10, bottom: 100, right: 100});
        expect(isElementFullyVisible(element)).toBe(true);
    });

    it('returns true when the element exactly fills the viewport', () => {
        let element = makeElement({top: 0, left: 0, bottom: window.innerHeight, right: window.innerWidth});
        expect(isElementFullyVisible(element)).toBe(true);
    });

    it('returns false when the element is above the viewport', () => {
        let element = makeElement({top: -10, left: 10, bottom: 100, right: 100});
        expect(isElementFullyVisible(element)).toBe(false);
    });

    it('returns false when the element is below the viewport', () => {
        let element = makeElement({top: 10, left: 10, bottom: window.innerHeight + 10, right: 100});
        expect(isElementFullyVisible(element)).toBe(false);
    });

    it('returns false when the element is left of the viewport', () => {
        let element = makeElement({top: 10, left: -10, bottom: 100, right: 100});
        expect(isElementFullyVisible(element)).toBe(false);
    });

    it('returns false when the element is right of the viewport', () => {
        let element = makeElement({top: 10, left: 10, bottom: 100, right: window.innerWidth + 10});
        expect(isElementFullyVisible(element)).toBe(false);
    });
});

// The map object group accessors reach the state manager and the MAP_OBJECT_GROUP_* constants through
// globals, so the suite installs them for the duration and restores them afterwards (the recipe
// documented in models/killzone.test.js). Test names follow the project's
// [function]_given[Condition]_returns[Result] convention rather than the prose style used above.
describe('getMapObjectGroup', () => {
    const originalGetState = globalThis.getState;

    // Every accessor paired with the constant it is supposed to look up. Kept exhaustive by
    // getMapObjectGroup_givenEveryRegisteredGroupName_hasAnAccessor below.
    const ACCESSORS = [
        ['getUserMousePositionMapObjectGroup', getUserMousePositionMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_USER_MOUSE_POSITION],
        ['getEnemyPatrolMapObjectGroup', getEnemyPatrolMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_ENEMY_PATROL],
        ['getEnemyMapObjectGroup', getEnemyMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_ENEMY],
        ['getEnemyPackMapObjectGroup', getEnemyPackMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_ENEMY_PACK],
        ['getEnemyForcesCheckpointMapObjectGroup', getEnemyForcesCheckpointMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT],
        ['getPathMapObjectGroup', getPathMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_PATH],
        ['getDungeonFloorSwitchMarkerMapObjectGroup', getDungeonFloorSwitchMarkerMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER],
        ['getDungeonStartMapObjectGroup', getDungeonStartMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_DUNGEON_START],
        ['getDungeonTransportMapObjectGroup', getDungeonTransportMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_DUNGEON_TRANSPORT],
        ['getBrushlineMapObjectGroup', getBrushlineMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_BRUSHLINE],
        ['getArrowMapObjectGroup', getArrowMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_ARROW],
        ['getMapIconMapObjectGroup', getMapIconMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_MAPICON],
        ['getKillZoneMapObjectGroup', getKillZoneMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_KILLZONE],
        ['getKillZonePathMapObjectGroup', getKillZonePathMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_KILLZONE_PATH],
        ['getMountableAreaMapObjectGroup', getMountableAreaMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_MOUNTABLE_AREA],
        ['getFloorUnionMapObjectGroup', getFloorUnionMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_FLOOR_UNION],
        ['getFloorUnionAreaMapObjectGroup', getFloorUnionAreaMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_FLOOR_UNION_AREA],
        ['getWalkGraphMapObjectGroup', getWalkGraphMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_WALK_GRAPH],
        ['getPlayerPositionMapObjectGroup', getPlayerPositionMapObjectGroup, MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_PLAYER_POSITION],
    ];

    /**
     * Installs a current map whose manager is the real MapObjectGroupManager prototype with getByName()
     * stubbed, so the accessors under test run through the production manager accessors.
     *
     * @param {Object|null} groupOrNull What the stubbed MapObjectGroupManager.getByName() should return.
     * @returns {function(string): *} The getByName spy, so tests can assert the name it was passed.
     */
    const stubMapWithGroup = (groupOrNull) => {
        let getByName = vi.fn(() => groupOrNull);
        let mapObjectGroupManager = fakeMapObjectGroupManager(getByName);
        globalThis.getState = () => ({getDungeonMap: () => ({mapObjectGroupManager})});

        return getByName;
    };

    /**
     * Installs a current map whose manager only has the given accessor, as a spy.
     *
     * @param {string} methodName
     * @param {Object|null} groupOrNull What the manager accessor should return.
     * @returns {function(): *} The manager accessor spy.
     */
    const stubMapWithManagerAccessor = (methodName, groupOrNull) => {
        let managerAccessor = vi.fn(() => groupOrNull);
        globalThis.getState = () => ({getDungeonMap: () => ({mapObjectGroupManager: {[methodName]: managerAccessor}})});

        return managerAccessor;
    };

    // util.js reads the constants as bare globals, which is what the concatenated bundle gives it
    const installedConstants = Object.keys(MAP_OBJECT_GROUP_CONSTANTS).filter(key => key.startsWith('MAP_OBJECT_GROUP_'));

    beforeEach(() => {
        installedConstants.forEach(key => globalThis[key] = MAP_OBJECT_GROUP_CONSTANTS[key]);
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        installedConstants.forEach(key => delete globalThis[key]);
    });

    it('getMapObjectGroup_givenNoStateManager_returnsNull', () => {
        // Arrange - what getState() falls back to on pages that are not a map
        globalThis.getState = () => false;

        // Act & Assert
        expect(getMapObjectGroup('killzone')).toBeNull();
    });

    it('getMapObjectGroup_givenStateWithoutDungeonMap_returnsNull', () => {
        // Arrange - the state manager exists but no map has registered itself yet
        globalThis.getState = () => ({getDungeonMap: () => null});

        // Act & Assert
        expect(getMapObjectGroup('killzone')).toBeNull();
    });

    it('getMapObjectGroup_givenGroupHiddenOnThisPage_returnsNull', () => {
        // Arrange - the page's hiddenMapObjectGroups option means the manager never created the group
        stubMapWithGroup(null);

        // Act & Assert
        expect(getMapObjectGroup('killzone')).toBeNull();
    });

    it('getMapObjectGroup_givenRegisteredGroup_returnsThatGroup', () => {
        // Arrange
        let killZoneMapObjectGroup = {name: 'killzone'};
        stubMapWithGroup(killZoneMapObjectGroup);

        // Act & Assert
        expect(getMapObjectGroup('killzone')).toBe(killZoneMapObjectGroup);
    });

    it.each(ACCESSORS)('%s_givenRegisteredGroup_looksUpItsOwnGroupName', (name, accessor, expectedGroupName) => {
        // Arrange
        let mapObjectGroup = {name: expectedGroupName};
        let getByName = stubMapWithGroup(mapObjectGroup);

        // Act
        let result = accessor();

        // Assert
        expect(result).toBe(mapObjectGroup);
        expect(getByName).toHaveBeenCalledWith(expectedGroupName);
    });

    it.each(ACCESSORS)('%s_givenCurrentMap_delegatesToTheManagerAccessorOfTheSameName', (name, accessor) => {
        // Arrange
        let mapObjectGroup = {name: name};
        let managerAccessor = stubMapWithManagerAccessor(name, mapObjectGroup);

        // Act
        let result = accessor();

        // Assert
        expect(result).toBe(mapObjectGroup);
        expect(managerAccessor).toHaveBeenCalledOnce();
    });

    it.each(ACCESSORS)('%s_givenGroupHiddenOnThisPage_returnsNull', (name, accessor) => {
        // Arrange
        stubMapWithGroup(null);

        // Act & Assert
        expect(accessor()).toBeNull();
    });

    it.each(ACCESSORS)('%s_givenNoStateManager_returnsNull', (name, accessor) => {
        // Arrange - what getState() falls back to on pages that are not a map
        globalThis.getState = () => false;

        // Act & Assert
        expect(accessor()).toBeNull();
    });

    it.each(ACCESSORS)('%s_givenStateWithoutDungeonMap_returnsNull', (name, accessor) => {
        // Arrange - the state manager exists but no map has registered itself yet
        globalThis.getState = () => ({getDungeonMap: () => null});

        // Act & Assert
        expect(accessor()).toBeNull();
    });

    it('getMapObjectGroup_givenEveryRegisteredGroupName_hasAnAccessor', () => {
        // Arrange - MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK is deliberately absent from
        // MAP_OBJECT_GROUP_NAMES (it is an alias of the map icon group), so it needs no accessor either
        let covered = ACCESSORS.map(([, , groupName]) => groupName);

        // Act & Assert - a new map object group must come with an accessor of its own
        expect(covered.slice().sort()).toEqual(MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_NAMES.slice().sort());
    });

    it('getKillZones_givenRegisteredGroup_returnsTheKillZoneGroup', () => {
        // Arrange
        let killZoneMapObjectGroup = {name: 'killzone'};
        let getByName = stubMapWithGroup(killZoneMapObjectGroup);

        // Act & Assert
        expect(getKillZones()).toBe(killZoneMapObjectGroup);
        expect(getByName).toHaveBeenCalledWith(MAP_OBJECT_GROUP_CONSTANTS.MAP_OBJECT_GROUP_KILLZONE);
    });

    it('getKillZones_givenNoStateManager_returnsNull', () => {
        // Arrange - the console shorthands delegate, so they inherit the null-safety
        globalThis.getState = () => false;

        // Act & Assert
        expect(getKillZones()).toBeNull();
    });
});
