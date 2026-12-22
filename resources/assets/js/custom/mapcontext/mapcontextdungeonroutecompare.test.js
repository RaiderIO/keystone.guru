import {rawMapContext} from '../../test/fixtures/rawMapContext.js';
import {MapContextDungeonRouteCompare} from './mapcontextdungeonroutecompare.ts';

describe('MapContextDungeonRouteCompare', () => {
    test('getDungeonRoutes_givenRoutesInThePayload_returnsThemInOrder', () => {
        // Arrange
        const mapContext = new MapContextDungeonRouteCompare(rawMapContext({dungeonRoutes: [{publicKey: 'b'}, {publicKey: 'a'}]}));

        // Act
        const dungeonRoutes = mapContext.getDungeonRoutes();

        // Assert
        expect(dungeonRoutes.map(dungeonRoute => dungeonRoute.publicKey)).toEqual(['b', 'a']);
    });

    test('getDungeonRoutes_givenNoRoutesInThePayload_returnsNone', () => {
        // Arrange
        const mapContext = new MapContextDungeonRouteCompare(rawMapContext());

        // Act
        const dungeonRoutes = mapContext.getDungeonRoutes();

        // Assert
        expect(dungeonRoutes).toEqual([]);
    });
});
