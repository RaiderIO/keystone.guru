export class HeatOptionMinOpacityHandler {
    declare min: number;
    declare max: number;
    declare rangeSlider: any;

    constructor(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider = null;
    }

    apply(selector: string, options?: Record<string, any>) {
        this.rangeSlider = $(selector).rangeSlider($.extend({
            type: 'single',
            min: this.min,
            max: this.max,
            step: 0.01,
        }, options)).data('rangeSlider');
    }

    update(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider.update({
            min: this.min,
            max: this.max,
        });
    }
}
