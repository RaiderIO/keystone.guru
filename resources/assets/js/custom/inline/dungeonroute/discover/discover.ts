import {CarouselHandler} from '../../common/dungeonroute/handlers/carouselhandler.ts';
import {InlineCode} from '../../inlinecode.ts';

export class DungeonRouteDiscoverDiscover extends InlineCode {

    activate() {
        super.activate();
        (new CarouselHandler()).refreshCarousel();
        (new ThumbnailRefresh()).refreshHandlers();

        document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => bootstrap.Popover.getOrCreateInstance(el));
    }

    cleanup() {
    }
}
