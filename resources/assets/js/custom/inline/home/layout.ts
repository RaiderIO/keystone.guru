import {CarouselHandler} from '../common/dungeonroute/handlers/carouselhandler.ts';
import {ThumbnailRefresh} from '../dungeonroute/discover/thumbnailrefresh.ts';
import {InlineCode} from '../inlinecode.ts';
import type {InlineCodeOptions} from '../inlinecode.ts';

export class HomeLayout extends InlineCode {
    declare options: InlineCodeOptions;

    activate() {
        super.activate();

        (new CarouselHandler()).refreshCarousel();
        (new ThumbnailRefresh()).refreshHandlers();

        document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => bootstrap.Popover.getOrCreateInstance(el));
    }
}
