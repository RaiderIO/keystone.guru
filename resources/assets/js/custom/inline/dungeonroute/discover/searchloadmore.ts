import {SearchHandlerDungeonRouteCategory} from '../../common/search/searchhandlerdungeonroutecategory.js';
import {InlineCode} from '../../inlinecode.ts';

export interface DungeonRouteDiscoverSearchLoadMoreOptions {
    routeContainerListSelector: string;
    routeLoadMoreSelector: string;
    /** Never set: common/search/loadmore passes routeLoaderSelector instead. */
    loaderSelector?: string;
    category: string;
    loadMoreOffset: number;
    loadMoreCount: number;
    gameVersion: {id: number};
    /** Null on discover pages that are not scoped to a dungeon. */
    dungeon: {id: number} | null;
}

export class DungeonRouteDiscoverSearchLoadMore extends InlineCode {
    declare options: DungeonRouteDiscoverSearchLoadMoreOptions;
    declare searchHandler: SearchHandlerDungeonRouteCategory;

    activate() {
        let self = this;

        this.searchHandler = new SearchHandlerDungeonRouteCategory(
            this.options.routeContainerListSelector,
            this.options.routeLoadMoreSelector,
            this.options.category, {
                loaderSelector: this.options.loaderSelector,
                offset: this.options.loadMoreOffset,
                limit: this.options.loadMoreCount,
                data: {
                    gameVersion: this.options.gameVersion.id,
                    dungeon: this.options.dungeon?.id ?? null,
                },
                beforeSend: function () {
                    $(self.options.loaderSelector!).show();
                },
                complete: function () {
                    $(self.options.loaderSelector!).hide();
                }
            });
    }
}
