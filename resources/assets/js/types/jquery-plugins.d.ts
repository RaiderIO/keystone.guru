/**
 * The project's own jQuery plugins, assigned on $.fn by the files named per member.
 */
interface JQuery<TElement = HTMLElement> {
    // resources/assets/js/range-slider.js
    rangeSlider(options: Record<string, any>): this;
    // resources/assets/js/thumbnail-carousel.js
    thumbnailCarousel(options?: Record<string, any>): this;
    // resources/assets/js/password-strength.js
    passwordStrength(options?: Record<string, any>): this;
    // resources/assets/js/custom/inline/layouts/app.js
    refreshTooltips(): this;
    toggleTooltips(enabled?: boolean): void;
    if(condition: boolean, closure: () => void): this;
}

// lang.js keeps its loaded messages and active locale on the instance; its typings leave both out
declare module 'lang.js' {
    export default interface Lang {
        messages: Record<string, any>;
        locale: string;
    }
}
