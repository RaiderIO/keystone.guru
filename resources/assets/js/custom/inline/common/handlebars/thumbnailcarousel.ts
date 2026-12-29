export interface ThumbnailCarouselData {
    has_thumbnail: boolean;
    thumbnails: {url: string}[];
    dungeon: {key: string, expansion: {key: string}};
}

/**
 * Renders the thumbnails of a route; the image of its dungeon when it has none.
 */
export function handlebarsThumbnailCarouselParse(route: ThumbnailCarouselData): string {
    let sources = route.has_thumbnail
        ? route.thumbnails.map(thumbnail => thumbnail.url)
        : [`${thumbnailCarouselImageBaseUrl}/dungeons/${route.dungeon.expansion.key}/${route.dungeon.key}_3-2.jpg`];

    return Handlebars.templates['thumbnail_carousel']({
        items: sources.map(src => ({src}))
    });
}
