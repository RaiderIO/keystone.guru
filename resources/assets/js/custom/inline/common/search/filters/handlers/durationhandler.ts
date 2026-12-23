export class DurationHandler {
    declare min: number;
    declare max: number;
    declare rangeSlider: JQuery | null;

    constructor(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider = null;
    }

    apply(selector: string, options: Record<string, any>) {
        this.rangeSlider = $(selector).rangeSlider($.extend({
            grid: true,
            grid_snap: true,
            type: 'double',
            min: this.min,
            max: this.max,
            from: this.min,
            to: this.max,
        }, options));
    }
}
