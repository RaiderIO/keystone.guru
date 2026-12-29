import {SearchHandlerDungeonRouteCategory} from '../../common/search/searchhandlerdungeonroutecategory.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface DungeonRouteDiscoverSearchLoadMoreOptions {
    routeContainerListSelector: string;
    routeLoadMoreSelector: string;
    loaderSelector: string;
    searchUrl: string;
    loadMoreCount: number;
    gameVersion: {id: number};
    /** Null on discover pages that are not scoped to a dungeon. */
    dungeon: {id: number} | null;
    /** Null on discover pages that are not about a season. */
    seasonId: number | null;
    /** The page's own list is cached for hours, so its length is not a usable offset into the current one. */
    shownPublicKeys: string[];
}

export class DungeonRouteDiscoverSearchLoadMore extends InlineCode {
    declare options: DungeonRouteDiscoverSearchLoadMoreOptions;
    declare searchHandler: SearchHandlerDungeonRouteCategory;

    activate() {
        this.searchHandler = new SearchHandlerDungeonRouteCategory(
            this.options.routeContainerListSelector,
            this.options.routeLoadMoreSelector,
            {
                searchUrl: this.options.searchUrl,
                loaderSelector: this.options.loaderSelector,
                limit: this.options.loadMoreCount,
                data: {
                    gameVersion: this.options.gameVersion.id,
                    dungeon: this.options.dungeon?.id ?? null,
                    season: this.options.seasonId,
                    exclude: this.options.shownPublicKeys,
                },
            });
    }
}
