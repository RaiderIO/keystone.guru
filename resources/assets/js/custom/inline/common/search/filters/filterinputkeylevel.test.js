import {SearchFilterKeyLevel} from './filterinputkeylevel.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('SearchFilterKeyLevel.setKeyLevel', () => {
    test('setKeyLevel_givenPassThroughFilterWithoutSlider_storesTheLevels', () => {
        // Arrange
        const filter = new SearchFilterKeyLevel(null, () => {
        }, 2, 20);
        filter.setPassThrough(true);
        filter.activate();

        // Act
        const act = () => filter.setKeyLevel(5, 15);

        // Assert
        expect(act).not.toThrow();
        expect([filter.levelMin, filter.levelMax]).toEqual([5, 15]);
    });

    test('setKeyLevel_givenActivatedSlider_updatesTheSlider', () => {
        // Arrange
        const filter = new SearchFilterKeyLevel(null, () => {
        }, 2, 20);
        const update = vi.fn();
        filter.keyLevelHandler = {update: update};

        // Act
        filter.setKeyLevel(5, 15);

        // Assert
        expect(update).toHaveBeenCalledWith(5, 15);
    });
});
