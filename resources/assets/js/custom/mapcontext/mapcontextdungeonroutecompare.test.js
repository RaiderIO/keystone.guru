global.MapContextDungeonExplore = class MapContextDungeonExplore {
    constructor(options) {
        this._options = options;
    }
};

const {MapContextDungeonRouteCompare} = require('./mapcontextdungeonroutecompare');

describe('MapContextDungeonRouteCompare', () => {
    test('getDungeonRoutes_givenRoutesInThePayload_returnsThemInOrder', () => {
        // Arrange
        const mapContext = new MapContextDungeonRouteCompare({dungeonRoutes: [{publicKey: 'b'}, {publicKey: 'a'}]});

        // Act
        const dungeonRoutes = mapContext.getDungeonRoutes();

        // Assert
        expect(dungeonRoutes.map(dungeonRoute => dungeonRoute.publicKey)).toEqual(['b', 'a']);
    });

    test('getDungeonRoutes_givenNoRoutesInThePayload_returnsNone', () => {
        // Arrange
        const mapContext = new MapContextDungeonRouteCompare({});

        // Act
        const dungeonRoutes = mapContext.getDungeonRoutes();

        // Assert
        expect(dungeonRoutes).toEqual([]);
    });
});
