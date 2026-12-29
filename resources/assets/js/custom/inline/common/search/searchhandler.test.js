import {SearchHandler} from './searchhandler.ts';
import {SearchHandlerDungeonRouteCategory} from './searchhandlerdungeonroutecategory.ts';
import {SearchHandlerDungeonRoutePicker} from './searchhandlerdungeonroutepicker.ts';
import {SearchHandlerHeatmap} from './searchhandlerheatmap.ts';
import {SearchParams} from './searchparams.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('SearchHandler.search', () => {
    let request;

    beforeEach(() => {
        vi.stubGlobal('SearchParams', SearchParams);
        vi.stubGlobal('defaultAjaxErrorFn', vi.fn());
        vi.spyOn($, 'ajax').mockImplementation((settings) => {
            request = settings;

            return {abort: vi.fn()};
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        $(window).off('resize scroll');
    });

    it('search_givenASearchUrl_requestsIt', () => {
        new SearchHandler({searchUrl: '/ajax/search'}).search(new SearchParams([]));

        expect(request.url).toBe('/ajax/search');
    });

    it.each([
        ['TheBaseHandler', () => new SearchHandler({}), 1],
        ['TheHeatmapWithItsSnackbar', () => new SearchHandlerHeatmap({}), 0],
        ['ThePickerWithItsErrorState', () => new SearchHandlerDungeonRoutePicker({}), 0],
        ['LoadingMoreWhileScrolling', () => new SearchHandlerDungeonRouteCategory('#list', '#more', {}), 0],
    ])('search_given%sAndAFailure_notifiesAsExpected', (_, makeHandler, expectedNotifications) => {
        const error = vi.fn();
        makeHandler().search(new SearchParams([]), {error: error});

        request.error({status: 500}, 'error', 'Internal Server Error');

        expect(error).toHaveBeenCalledOnce();
        expect(defaultAjaxErrorFn).toHaveBeenCalledTimes(expectedNotifications);
    });
});
