export class KeyLevelHandler {
    declare min: number;
    declare max: number;
    declare options: Record<string, any> | null | undefined;
    declare rangeSlider: any;

    constructor(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.options = null;
        this.rangeSlider = null;
    }

    apply(selector: string, options?: Record<string, any>) {
        this.options = options;
        this.rangeSlider = $(selector).rangeSlider($.extend({
            grid: true,
            grid_snap: true,
            type: 'double',
            min: this.min,
            max: this.max,
            from: this.min,
            to: this.max,
        }, options)).data('rangeSlider');
    }

    update(min: number, max: number) {
        this.min = min;
        this.max = max;

        this.rangeSlider.update({
            min: this.min,
            max: this.max,
            from: this.options!.from ?? this.min,
            to: this.options!.to ?? this.max,
        });
    }
}
