import {MapContext} from './mapcontext.ts';

describe('MapContext', () => {
    test('getDungeonTransports_givenDungeonDataCachedWithoutTransports_returnsAnEmptyList', () => {
        // Arrange - dungeon data cached before transports existed has no dungeonTransports key
        const mapContext = Object.create(MapContext.prototype);
        mapContext._options = {dungeon: {dungeonStarts: []}};

        // Act
        const dungeonTransports = mapContext.getDungeonTransports();

        // Assert
        expect(dungeonTransports).toEqual([]);
    });

    test('getDungeonTransports_givenDungeonDataWithTransports_returnsThem', () => {
        // Arrange
        const mapContext = Object.create(MapContext.prototype);
        mapContext._options = {dungeon: {dungeonTransports: [{id: 7}]}};

        // Act
        const dungeonTransports = mapContext.getDungeonTransports();

        // Assert
        expect(dungeonTransports).toEqual([{id: 7}]);
    });

    test.each([
        'getEnemyForcesRequiredTeeming',
        'getEnemyForcesShrouded',
        'getEnemyForcesShroudedZulGamux',
    ])('%s_givenMappingVersionWithoutThem_returnsZero', (method) => {
        // Arrange
        const mapContext = Object.create(MapContext.prototype);
        mapContext._options = {
            mappingVersion: {
                enemy_forces_required_teeming: null,
                enemy_forces_shrouded: null,
                enemy_forces_shrouded_zul_gamux: null,
            },
        };

        // Act
        const enemyForces = mapContext[method]();

        // Assert
        expect(enemyForces).toBe(0);
    });

    describe('getNpcWorthScore', () => {
        const npcWorthScores = {
            42: [
                {key_level_min: 2, key_level_max: 6, run_count: 30, score: 1.5, kill_rate: 0.9, wipe_rate: null},
                {key_level_min: 7, key_level_max: 11, run_count: 50, score: -0.4, kill_rate: 0.6, wipe_rate: null},
                {key_level_min: 20, key_level_max: null, run_count: 10, score: null, kill_rate: 0.1, wipe_rate: null},
            ],
        };

        /**
         * @param {Object|undefined} scores
         */
        function makeMapContext(scores) {
            const mapContext = Object.create(MapContext.prototype);
            mapContext._options = scores === undefined ? {} : {npcWorthScores: scores};

            return mapContext;
        }

        test.each([
            [6, 2],
            [7, 7],
            [11, 7],
            [25, 20],
        ])('getNpcWorthScore_givenKeyLevel%i_returnsTheBracketStartingAt%i', (keyLevel, expectedKeyLevelMin) => {
            // Arrange
            const mapContext = makeMapContext(npcWorthScores);

            // Act
            const worthScore = mapContext.getNpcWorthScore(42, keyLevel);

            // Assert
            expect(worthScore?.key_level_min).toBe(expectedKeyLevelMin);
        });

        test('getNpcWorthScore_givenAKeyLevelBetweenBrackets_returnsNull', () => {
            // Arrange
            const mapContext = makeMapContext(npcWorthScores);

            // Act
            const worthScore = mapContext.getNpcWorthScore(42, 14);

            // Assert
            expect(worthScore).toBeNull();
        });

        test('getNpcWorthScore_givenNoKeyLevel_returnsTheBracketWithTheMostRuns', () => {
            // Arrange
            const mapContext = makeMapContext(npcWorthScores);

            // Act
            const worthScore = mapContext.getNpcWorthScore(42);

            // Assert
            expect(worthScore?.key_level_min).toBe(7);
        });

        test.each([
            ['an unknown npc', npcWorthScores, 43],
            ['a map context without scores', undefined, 42],
        ])('getNpcWorthScore_given%s_returnsNull', (description, scores, npcId) => {
            // Arrange
            const mapContext = makeMapContext(scores);

            // Act
            const worthScore = mapContext.getNpcWorthScore(npcId);

            // Assert
            expect(worthScore).toBeNull();
        });
    });
});
