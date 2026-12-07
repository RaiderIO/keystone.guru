// ---------------------------------------------------------------------------
// See the recipe at the top of ../models/killzone.test.js: fake the base class instead of constructing the real
// (heavy) MapContext.
// ---------------------------------------------------------------------------

global.MapContextMappingVersion = class MapContextMappingVersion {
    constructor(options) {
        this._options = options;
    }
};

global.lang = {
    get: (key) => ({
        'dungeons.classic.deadmines': 'The Deadmines',
        'dungeons.classic.blackfathom_deeps': 'Blackfathom Deeps',
        'dungeons.classic.wailing_caverns': 'Wailing Caverns',
    })[key] ?? key,
};

const {MapContextMappingVersionEdit} = require('./mapcontextmappingversionedit');

const buildMapContext = () => new MapContextMappingVersionEdit({
    dungeon: {id: 1},
    dungeonSelectValues: [
        {id: 3, name: 'dungeons.classic.wailing_caverns'},
        {id: 1, name: 'dungeons.classic.deadmines'},
        {id: 2, name: 'dungeons.classic.blackfathom_deeps'},
    ],
});

describe('MapContextMappingVersionEdit', () => {
    test('getDungeonSelectValues_givenNoArgument_returnsEveryDungeonTranslatedAndSortedByName', () => {
        // Arrange
        const mapContext = buildMapContext();

        // Act
        const selectValues = mapContext.getDungeonSelectValues();

        // Assert
        expect(selectValues).toEqual([
            {id: 2, name: 'Blackfathom Deeps'},
            {id: 1, name: 'The Deadmines'},
            {id: 3, name: 'Wailing Caverns'},
        ]);
    });

    test('getDungeonSelectValues_givenIncludeCurrentDungeonFalse_returnsEveryOtherDungeonTranslatedAndSortedByName', () => {
        // Arrange
        const mapContext = buildMapContext();

        // Act
        const selectValues = mapContext.getDungeonSelectValues(false);

        // Assert
        expect(selectValues).toEqual([
            {id: 2, name: 'Blackfathom Deeps'},
            {id: 3, name: 'Wailing Caverns'},
        ]);
    });

    test('getDungeonSelectValues_givenNoDungeonSelectValues_returnsAnEmptyList', () => {
        // Arrange
        const mapContext = new MapContextMappingVersionEdit({dungeon: {id: 1}});

        // Act
        let selectValues;
        const getSelectValues = () => {
            selectValues = mapContext.getDungeonSelectValues();
        };

        // Assert
        expect(getSelectValues).not.toThrow();
        expect(selectValues).toEqual([]);
    });

    test('getFloorById_givenFloorOutsideTheVisibleFloors_returnsThatFloor', () => {
        // Arrange
        const mapContext = new MapContextMappingVersionEdit({
            dungeon: {id: 1},
            visibleFloors: [{id: 10, name: 'floors.facade', facade: 1}],
            floors: [{id: 10, name: 'floors.facade', facade: 1}, {id: 11, name: 'floors.upper', facade: 0}],
        });

        // Act
        const floor = mapContext.getFloorById(11);

        // Assert
        expect(floor).toEqual({id: 11, name: 'floors.upper', facade: 0});
    });

    test('getFloorById_givenUnknownFloor_returnsFalse', () => {
        // Arrange
        const mapContext = new MapContextMappingVersionEdit({
            dungeon: {id: 1},
            visibleFloors: [{id: 10, name: 'floors.facade', facade: 1}],
            floors: [{id: 10, name: 'floors.facade', facade: 1}],
        });

        // Act
        const floor = mapContext.getFloorById(99);

        // Assert
        expect(floor).toBe(false);
    });

    test('getFloorSelectValues_givenFacadeOnlyVisible_returnsEveryOtherFloorOfTheDungeon', () => {
        // Arrange
        const mapContext = new MapContextMappingVersionEdit({
            dungeon: {id: 1},
            visibleFloors: [{id: 10, name: 'floors.facade', facade: 1}],
            floors: [
                {id: 10, name: 'floors.facade', facade: 1},
                {id: 11, name: 'floors.upper', facade: 0},
                {id: 12, name: 'floors.lower', facade: 0},
            ],
        });

        // Act
        const selectValues = mapContext.getFloorSelectValues(10);

        // Assert
        expect(selectValues).toEqual([
            {id: 11, name: 'floors.upper'},
            {id: 12, name: 'floors.lower'},
        ]);
    });
});
