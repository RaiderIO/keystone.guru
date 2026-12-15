import {CarouselHandler} from '../dungeonroute/handlers/carouselhandler.js';
import {SearchHandler} from './searchhandler.js';

/** @typedef {import('./searchhandler.js').SearchHandlerOptions} SearchHandlerOptions */
/** @typedef {import('./searchhandler.js').SearchHandlerSearchOptions} SearchHandlerSearchOptions */

export class SearchHandlerDungeonRoute extends SearchHandler {
    /**
     * @param {string} targetContainerSelector
     * @param {string} loadMoreSelector
     * @param {SearchHandlerOptions} options
     */
    constructor(targetContainerSelector, loadMoreSelector, options) {
        super(options);

        let self = this;

        this.targetContainerSelector = targetContainerSelector;
        this.loadMoreSelector = loadMoreSelector;

        this.offset = typeof options.offset !== 'undefined' ? options.offset : 0;
        this.limit = typeof options.limit !== 'undefined' ? options.limit : 10;
        this.hasMore = true;
        this.loading = false;
        /** {SearchParams} */
        this.previousSearchParams = null;

        $(window).on('resize scroll', function () {
            let inViewport = $(self.loadMoreSelector).isInViewport();

            if (!self.loading && inViewport && self.hasMore) {
                self.searchMore();
            }
        });
    }

    /**
     * @param {SearchParams} searchParams
     * @param {SearchHandlerSearchOptions} options
     */
    search(searchParams, options = {}) {
        console.assert(this instanceof SearchHandlerDungeonRoute, 'this is not a SearchHandlerDungeonRoute', this);
        let self = this;

        /** @type {SearchHandlerSearchOptions} */
        let extendedOptions = $.extend({}, options, {
            success: function (html, textStatus, xhr) {
                self.applySearchResultToContainer(searchParams, html);

                // Only if we actually get results back
                self.hasMore = xhr.status !== 204;
                if (self.hasMore) {
                    // Increase the offset so that we load new rows whenever we fetch more
                    self.offset += self.limit;
                }
            },
        });

        // New searches cause the "search more" offset to reset to 0
        if (typeof extendedOptions.resetOffset === 'undefined' || extendedOptions.resetOffset) {
            this.hasMore = true;
            this.offset = 0;
        }

        searchParams.addQueryParameters({
            offset: this.offset,
            limit: this.limit
        });
        searchParams.addQueryParameters(this.options.data);

        super.search(searchParams, extendedOptions);

        this.previousSearchParams = searchParams;
    }

    searchMore() {
        console.assert(this instanceof SearchHandlerDungeonRoute, 'this is not a SearchHandlerDungeonRoute', this);
        this.search(this.previousSearchParams ?? new SearchParams([]), $.extend({}, {
            resetOffset: false
        }, this.options));
    }

    applySearchResultToContainer(searchParams, html) {
        console.assert(this instanceof SearchHandlerDungeonRoute, 'this is not a SearchHandlerDungeonRoute', this);

        let $targetContainer = $(this.targetContainerSelector);
        if (searchParams.params.offset === 0) {
            $targetContainer.empty();
        }

        // Wrap the result in a container so that we can selectively refresh things
        let containerClass = `search_result_${searchParams.params.offset}`;
        let $container = $('<div/>').addClass(containerClass).append(html);

        $targetContainer.append($container);
        // Do init of html below here

        // Safe to call immediately: the carousel is laid out in percentages and no longer measures
        // the images, which is what lightslider needed them rendered for (#3595).
        (new CarouselHandler()).refreshCarousel(`.${containerClass}`);
        (new ThumbnailRefresh()).refreshHandlers();

        // Init the affix popovers
        document.querySelectorAll(`.${containerClass} [data-bs-toggle="popover"]`)
            .forEach((el) => bootstrap.Popover.getOrCreateInstance(el));
        refreshTooltips();
    }
}
