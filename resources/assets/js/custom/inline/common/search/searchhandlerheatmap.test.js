import {SearchHandlerHeatmap} from './searchhandlerheatmap.ts';

describe('SearchHandlerHeatmap loaderFn', () => {
    let runCountTemplate;
    let addSnackbar;

    beforeEach(() => {
        runCountTemplate = vi.fn(() => 'run count snackbar');
        addSnackbar = vi.fn(() => 'snackbar-id');
        global.Handlebars = {templates: {map_heatmapsearch_run_count: runCountTemplate}};
        global.isUserAdmin = false;
        global.csrfToken = 'csrf';
        global.getState = () => ({removeSnackbar: vi.fn(), addSnackbar: addSnackbar, isMapAdmin: () => false});
        global.lang = {get: (key, replacements) => `${key}:${replacements?.count}`};
        global.$ = {...global.$, extend: (target, ...sources) => Object.assign(target, ...sources)};
    });

    it('loaderFn_givenTheResponseJQueryParsed_readsItInsteadOfTheResponseText', () => {
        // Arrange
        const searchHandler = new SearchHandlerHeatmap({});

        // Act
        const loaderFn = () => searchHandler.options.loaderFn(false, 'not json', {responseJSON: {run_count: 12}});

        // Assert
        expect(loaderFn).not.toThrow();
        expect(runCountTemplate).toHaveBeenCalledWith(expect.objectContaining({run_count: 'js.run_count_label:12'}));
        expect(addSnackbar).toHaveBeenCalledWith('run count snackbar', {compact: true});
    });

    it.each([
        [true, 'js.no_data_for_season_label'],
        [false, 'js.too_much_data_label'],
    ])('loaderFn_givenRaiderIOHasNoAnswerAndIsPastSeason%s_shows_%s', (isPastSeason, expectedLabel) => {
        // Arrange
        const errorTemplate = vi.fn(() => 'error snackbar');
        global.Handlebars.templates.map_heatmapsearch_error_loading_data = errorTemplate;
        const searchHandler = new SearchHandlerHeatmap({isPastSeason: isPastSeason});

        // Act
        searchHandler.options.loaderFn(false, '{"message": "Invalid response from Raider.IO API"}', {});

        // Assert
        expect(errorTemplate).toHaveBeenCalledWith(expect.objectContaining({error: `${expectedLabel}:undefined`}));
    });

    it('loaderFn_givenOnlyTheResponseText_parsesIt', () => {
        // Arrange
        const searchHandler = new SearchHandlerHeatmap({});

        // Act
        searchHandler.options.loaderFn(false, '{"run_count": 7}', {});

        // Assert
        expect(runCountTemplate).toHaveBeenCalledWith(expect.objectContaining({run_count: 'js.run_count_label:7'}));
    });
});
