import {SearchParams} from '../../common/search/searchparams.js';
import {DungeonRouteDiscoverSearchLoadMore} from './searchloadmore.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

/**
 * Mirrors the options common/search/loadmore.blade.php passes.
 * @param {{id: number}|null} dungeon
 * @returns {DungeonRouteDiscoverSearchLoadMore}
 */
function buildLoadMore(dungeon) {
    return new DungeonRouteDiscoverSearchLoadMore('dungeonroute/discover/searchloadmore', 'dungeonroute/discover/searchloadmore', {
        category: 'new',
        gameVersion: {id: 1},
        dungeon: dungeon,
        routeContainerListSelector: '#category_route_list',
        routeLoadMoreSelector: '#category_route_load_more',
        loaderSelector: '#category_route_load_more_loader',
        loadMoreOffset: 10,
        loadMoreCount: 10,
    });
}

describe('DungeonRouteDiscoverSearchLoadMore.activate', () => {
    let ajaxSpy;

    beforeEach(() => {
        globalThis.SearchParams = SearchParams;
        ajaxSpy = vi.spyOn($, 'ajax').mockImplementation(() => ({abort: vi.fn()}));
    });

    afterEach(() => {
        delete globalThis.SearchParams;
        $(window).off('resize scroll');
    });

    it('activate_givenNoDungeon_loadsMoreWithoutADungeonFilter', () => {
        // Arrange
        const loadMore = buildLoadMore(null);

        // Act
        const activate = () => loadMore.activate();
        expect(activate).not.toThrow();
        loadMore.searchHandler.searchMore();

        // Assert
        expect(ajaxSpy).toHaveBeenCalledTimes(1);
        const request = ajaxSpy.mock.calls[0][0];
        expect(request.url).toBe('/ajax/search/new');
        expect(request.data).toEqual({offset: 10, limit: 10, gameVersion: 1, dungeon: null});
    });

    it('activate_givenADungeon_loadsMoreForThatDungeon', () => {
        // Arrange
        const loadMore = buildLoadMore({id: 42});

        // Act
        loadMore.activate();
        loadMore.searchHandler.searchMore();

        // Assert
        expect(ajaxSpy).toHaveBeenCalledTimes(1);
        expect(ajaxSpy.mock.calls[0][0].data).toEqual({offset: 10, limit: 10, gameVersion: 1, dungeon: 42});
    });

    it('activate_givenARequest_showsTheLoaderUntilItCompletes', () => {
        // Arrange
        document.body.innerHTML = '<div id="category_route_load_more_loader" style="display: none;"></div>';
        const loader = document.getElementById('category_route_load_more_loader');
        const loadMore = buildLoadMore(null);
        loadMore.activate();
        loadMore.searchHandler.searchMore();
        const request = ajaxSpy.mock.calls[0][0];

        // Act
        request.beforeSend();
        const displayWhileLoading = loader.style.display;
        request.complete({responseText: ''}, 'success');

        // Assert
        expect(displayWhileLoading).not.toBe('none');
        expect(loader.style.display).toBe('none');
    });
});
