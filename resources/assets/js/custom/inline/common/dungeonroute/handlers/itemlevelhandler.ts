export class ItemLevelHandler {
    declare min: number;
    declare max: number;
    declare from: number;
    declare to: number;
    declare rangeSlider: any;

    /**
     * @param min The lowest item level the slider offers.
     * @param max The highest item level the slider offers.
     */
    constructor(from: number, to: number, min: number = 240, max: number = 999) {
        this.min = min;
        this.max = max;

        this.from = from;
        this.to = to;

        this.rangeSlider = null;
    }

    apply(selector: string, options?: Record<string, any>) {
        this.rangeSlider = $(selector).rangeSlider($.extend({
            grid: true,
            grid_snap: true,
            type: 'double',
            min: this.min,
            max: this.max,
            from: this.from,
            to: this.to,
        }, options)).data('rangeSlider');
    }

    update(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider.update({
            min: this.min,
            max: this.max,
            from: this.from,
            to: this.to,
        });
    }
}
