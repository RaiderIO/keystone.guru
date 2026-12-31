import {CarouselHandler} from '../dungeonroute/handlers/carouselhandler.ts';
import {SearchHandler} from './searchhandler.ts';
import type {SearchHandlerOptions, SearchHandlerSearchOptions} from './searchhandler.ts';
import type {AjaxRequestOptions} from '../../../ajaxrequest.ts';

export class SearchHandlerDungeonRoute extends SearchHandler {
    declare targetContainerSelector: string;
    declare loadMoreSelector: string;
    declare offset: number;
    declare limit: number;
    declare hasMore: boolean;
    declare previousSearchParams: SearchParams | null;

    constructor(targetContainerSelector: string, loadMoreSelector: string, options: SearchHandlerOptions) {
        super(options);

        let self = this;

        this.targetContainerSelector = targetContainerSelector;
        this.loadMoreSelector = loadMoreSelector;

        this.offset = typeof options.offset !== 'undefined' ? options.offset : 0;
        this.limit = typeof options.limit !== 'undefined' ? options.limit : 10;
        this.hasMore = true;
        this.loading = false;
        this.previousSearchParams = null;

        $(window).on('resize scroll', function () {
            let inViewport = $(self.loadMoreSelector).isInViewport();

            if (!self.loading && inViewport && self.hasMore) {
                self.searchMore();
            }
        });
    }

    protected getAjaxOptions(): AjaxRequestOptions {
        return {
            // Scrolling sends these, again on every scroll event while the loader stays in view
            notifyError: false,
        };
    }

    search(searchParams: SearchParams, options: SearchHandlerSearchOptions = {}) {
        console.assert(this instanceof SearchHandlerDungeonRoute, 'this is not a SearchHandlerDungeonRoute', this);
        let self = this;

        // New searches cause the "search more" offset to reset to 0
        let resetOffset = options.resetOffset ?? true;

        let extendedOptions: SearchHandlerSearchOptions = $.extend({}, options, {
            success: function (html: string, textStatus: string, xhr: JQuery.jqXHR) {
                self.applySearchResultToContainer(searchParams, html, resetOffset);

                // Only if we actually get results back
                self.hasMore = xhr.status !== 204;
                if (self.hasMore) {
                    // Increase the offset so that we load new rows whenever we fetch more
                    self.offset += self.limit;
                }
            },
        });

        if (resetOffset) {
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

    /**
     * @param replace False to add to what the container already shows.
     */
    applySearchResultToContainer(searchParams: SearchParams, html: string, replace: boolean) {
        console.assert(this instanceof SearchHandlerDungeonRoute, 'this is not a SearchHandlerDungeonRoute', this);

        let $targetContainer = $(this.targetContainerSelector);
        if (replace) {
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
