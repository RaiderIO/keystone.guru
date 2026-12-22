import {SearchHandlerDungeonRouteCategory} from '../../common/search/searchhandlerdungeonroutecategory.js';
import {InlineCode} from '../../inlinecode.ts';

/**
 * @typedef {Object} DungeonRouteDiscoverSearchLoadMoreOptions
 * @property {string} routeContainerListSelector
 * @property {string} routeLoadMoreSelector
 * @property {string} loaderSelector
 * @property {string} category
 * @property {number} loadMoreOffset
 * @property {number} loadMoreCount
 * @property {{id: number}} gameVersion
 * @property {{id: number}|null} dungeon Null on discover pages that are not scoped to a dungeon.
 */

/**
 * @property {DungeonRouteDiscoverSearchLoadMoreOptions} options
 */
export class DungeonRouteDiscoverSearchLoadMore extends InlineCode {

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
                    $(self.options.loaderSelector).show();
                },
                complete: function () {
                    $(self.options.loaderSelector).hide();
                }
            });
    }
}
