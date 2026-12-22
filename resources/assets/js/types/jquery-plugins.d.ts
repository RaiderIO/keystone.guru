/**
 * The project's own jQuery plugins, assigned on $.fn by the files named per member.
 */
interface JQuery<TElement = HTMLElement> {
    // resources/assets/js/range-slider.ts
    rangeSlider(options?: Record<string, any>): this;
    // resources/assets/js/star-rating.ts
    starRating(options?: Record<string, any>): this;
    // resources/assets/js/thumbnail-carousel.ts
    thumbnailCarousel(options?: Record<string, any>): this;
    // resources/assets/js/password-strength.ts
    passwordStrength(options?: Record<string, any>): this;
    // resources/assets/js/custom/inline/layouts/app.ts
    refreshTooltips(): this;
    toggleTooltips(enabled?: boolean): void;
    if(condition: boolean, closure: () => void): this;
}
