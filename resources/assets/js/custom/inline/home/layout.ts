import {CarouselHandler} from '../common/dungeonroute/handlers/carouselhandler.js';
import {ThumbnailRefresh} from '../dungeonroute/discover/thumbnailrefresh.ts';
import {InlineCode} from '../inlinecode.ts';

export class HomeLayout extends InlineCode {
    activate() {
        super.activate();

        (new CarouselHandler()).refreshCarousel();
        (new ThumbnailRefresh()).refreshHandlers();

        document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => bootstrap.Popover.getOrCreateInstance(el));
    }
}
