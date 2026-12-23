export class MinSamplesRequiredHandler {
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
            grid: true,
            grid_snap: true,
            type: 'single',
            min: this.min,
            max: this.max,
        }, options)).data('rangeSlider');
    }

    update(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider.update({
            min: this.min,
            max: this.max,
            from: this.min,
            to: this.max,
        });
    }
}
