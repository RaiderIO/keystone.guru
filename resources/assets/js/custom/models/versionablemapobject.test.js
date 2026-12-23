import {DungeonMap} from '../dungeonmap.ts';
import {VersionableMapObject} from './versionablemapobject.ts';

// ---------------------------------------------------------------------------
// A versionable map object saves and deletes under the mapping version it belongs to, unless it opts out.
// ---------------------------------------------------------------------------

afterEach(() => {
    vi.restoreAllMocks();
});

/**
 * @param {Object} options
 * @returns {VersionableMapObject}
 */
function buildVersionableMapObject(options) {
    global.getState = () => ({
        getMapContext: () => ({getMappingVersion: () => ({id: 7})}),
        hasPatreonBenefit: () => false,
    });
    const map = Object.create(DungeonMap.prototype);
    map.options = {factions: [], teemingOptions: []};
    map.register = vi.fn();

    return new VersionableMapObject(map, null, options);
}

describe('VersionableMapObject.constructor', () => {
    it('constructor_givenName_returnsRouteSuffixUnderTheMappingVersion', () => {
        // Arrange
        const options = {name: 'enemy'};

        // Act
        const mapObject = buildVersionableMapObject(options);

        // Assert
        expect(mapObject.options.route_suffix).toBe('mappingVersion/7/enemy');
        expect(mapObject.mapping_version_id).toBe(7);
    });

    it('constructor_givenRouteSuffix_returnsThatRouteSuffixUnderTheMappingVersion', () => {
        // Arrange
        const options = {name: 'map_icon', route_suffix: 'mapicon'};

        // Act
        const mapObject = buildVersionableMapObject(options);

        // Assert
        expect(mapObject.options.route_suffix).toBe('mappingVersion/7/mapicon');
    });

    it('constructor_givenIgnoreMappingVersionSuffix_returnsRouteSuffixWithoutTheMappingVersion', () => {
        // Arrange
        const options = {name: 'map_icon', route_suffix: 'mapicon', ignore_mapping_version_suffix: true};

        // Act
        const mapObject = buildVersionableMapObject(options);

        // Assert
        expect(mapObject.options.route_suffix).toBe('mapicon');
        expect(mapObject.mapping_version_id).toBe(7);
    });
});
