import {SearchFilterClasses} from './filterselectclasses.ts';
import {SearchFilterClassesPlayerDeaths} from './filterselectclassesplayerdeaths.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

const Lang = require('lang.js');

const MESSAGES = {
    'en.js': {
        filter_input_select_classes_header:               'Classes: :classes',
        filter_input_select_classes_player_deaths_header: 'Classes (deaths): :classes',
    },
};

describe('SearchFilterClassesPlayerDeaths', () => {
    beforeEach(() => {
        globalThis.lang = new Lang({messages: MESSAGES, locale: 'en'});
        vi.spyOn(SearchFilterClasses.prototype, '_getClassNames').mockReturnValue(['Mage', 'Rogue']);
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    test('getFilterHeaderText_givenBothClassFilters_returnsATextOfItsOwnForEach', () => {
        // Arrange
        const classes = new SearchFilterClasses(null, () => {}, {passThrough: true});
        const deaths  = new SearchFilterClassesPlayerDeaths(null, () => {}, {passThrough: true});

        // Act
        const texts = [classes.getFilterHeaderText(), deaths.getFilterHeaderText()];

        // Assert
        expect(texts).toEqual(['Classes: Mage, Rogue', 'Classes (deaths): Mage, Rogue']);
    });
});
