/**
 * The jQuery plugins the app registers on $.fn itself.
 */
interface JQuery<TElement = HTMLElement> {
    // resources/assets/js/range-slider.js
    rangeSlider(options?: object): this;
    // resources/assets/js/star-rating.js
    starRating(options?: object): this;
    // resources/assets/js/custom/inline/layouts/app.js
    refreshTooltips(): this;
}
