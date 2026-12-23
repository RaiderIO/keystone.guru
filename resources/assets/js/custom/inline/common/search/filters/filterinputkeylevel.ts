import {KeyLevelHandler} from '../../dungeonroute/handlers/keylevelhandler.js';
import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterKeyLevel extends SearchFilterInput {
    declare levelMin: number;
    declare levelMax: number;
    declare keyLevelHandler: KeyLevelHandler | null;

    constructor(selector: string, onChange: () => void, levelMin: number, levelMax: number) {
        super(selector, onChange);

        this.levelMin = levelMin;
        this.levelMax = levelMax;
        this.keyLevelHandler = null;
        this.passThroughValue = `${levelMin};${levelMax}`;
    }

    activate() {
        super.activate();

        let self = this;

        // Level
        if (!this.passThrough) {
            (this.keyLevelHandler = new KeyLevelHandler(this.levelMin, this.levelMax)).apply(this.selector, {
                onFinish: function () {
                    self.onChange();
                }
            });
        }
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_key_level_header')
            .replace(':value', this.getValue().replace(';', ' - '));
    }

    getDefaultValue(): string {
        return `${this.levelMin};${this.levelMax}`;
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

    setKeyLevel(min: number, max: number) {
        this.levelMin = min;
        this.levelMax = max;

        if (this.keyLevelHandler !== null) {
            this.keyLevelHandler.update(min, max);
        }
    }
}
