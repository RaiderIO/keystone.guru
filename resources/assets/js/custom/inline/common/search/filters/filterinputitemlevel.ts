import {ItemLevelHandler} from '../../dungeonroute/handlers/itemlevelhandler.js';
import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterItemLevel extends SearchFilterInput {
    declare itemLevelMin: number;
    declare itemLevelMax: number;
    declare sliderBounds: {min: number, max: number} | null;
    declare levelHandler: ItemLevelHandler | null;

    /**
     * @param itemLevelMin The default lower bound of the selection.
     * @param itemLevelMax The default upper bound of the selection.
     * @param sliderBounds The item levels the slider offers; null for the
     * ItemLevelHandler's own.
     */
    constructor(selector: string, onChange: () => void, itemLevelMin: number, itemLevelMax: number, sliderBounds: {min: number, max: number} | null = null) {
        super(selector, onChange);

        this.itemLevelMin = itemLevelMin;
        this.itemLevelMax = itemLevelMax;
        this.sliderBounds = sliderBounds;
        this.levelHandler = null;
        this.passThroughValue = `${itemLevelMin};${itemLevelMax}`;
    }

    activate() {
        super.activate();

        let self = this;

        // Level
        if (!this.passThrough) {
            (this.levelHandler = this.sliderBounds === null ?
                new ItemLevelHandler(this.itemLevelMin, this.itemLevelMax) :
                new ItemLevelHandler(this.itemLevelMin, this.itemLevelMax, this.sliderBounds.min, this.sliderBounds.max)
            ).apply(this.selector, {
                onFinish: function () {
                    self.onChange();
                }
            });
        }
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_item_level_header')
            .replace(':value', this.getValue().replace(';', ' - '));
    }

    getDefaultValue(): string {
        return `${this.itemLevelMin};${this.itemLevelMax}`;
    }

    setValue(value: string) {
        if (this.passThrough) {
            super.setValue(value);
        } else {
            $(this.selector).data('rangeSlider').update({
                from: value.split(';')[0],
                to: value.split(';')[1],
            });
        }
    }

    setItemLevel(min: number, max: number) {
        this.itemLevelMin = min;
        this.itemLevelMax = max;

        if (this.levelHandler !== null) {
            this.levelHandler.update(min, max);
        }
    }

    getParamsOverride() {
        let split = this.getValue().split(';');
        return {
            'minItemLevel': parseInt(split[0]),
            'maxItemLevel': parseInt(split[1]),
        }
    }

    setValueOverride(name: string, value: string) {
        let split = this.getValue().split(';');

        if (name === 'minItemLevel') {
            this.setValue(`${value};${split[1]}`);
        } else if (name === 'maxItemLevel') {
            this.setValue(`${split[0]};${value}`);
        } else {
            console.error(`Invalid name ${name} for Item level filter override`);
        }
    }

    getDefaultValueOverride(name: string) {
        let result = 0;

        if (name === 'minItemLevel') {
            result = this.itemLevelMin;
        } else if (name === 'maxItemLevel') {
            result = this.itemLevelMax;
        } else {
            console.error(`Invalid name ${name} for Item level filter override`);
        }

        return result;
    }
}
