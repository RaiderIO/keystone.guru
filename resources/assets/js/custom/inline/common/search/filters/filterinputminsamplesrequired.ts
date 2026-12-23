import {MinSamplesRequiredHandler} from '../../dungeonroute/handlers/minsamplesrequiredhandler.ts';
import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterMinSamplesRequired extends SearchFilterInput {
    declare minSamplesRequiredMin: number;
    declare minSamplesRequiredMax: number;
    declare minSamplesRequiredHandler: MinSamplesRequiredHandler | null;

    constructor(selector: string, onChange: () => void, minSamplesRequiredMin: number, minSamplesRequiredMax: number) {
        super(selector, onChange);

        this.minSamplesRequiredMin = minSamplesRequiredMin;
        this.minSamplesRequiredMax = minSamplesRequiredMax;
        this.minSamplesRequiredHandler = null;
    }

    activate() {
        super.activate();

        let self = this;

        // Level
        (this.minSamplesRequiredHandler = new MinSamplesRequiredHandler(this.minSamplesRequiredMin, this.minSamplesRequiredMax)).apply(this.selector, {
            onFinish: function () {
                self.onChange();
            }
        });
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_min_samples_required_header')
            .replace(':value', this.getValue());
    }

    setValue(value: string) {
        $(this.selector).data('rangeSlider').update({
            from: value
        });
    }
}
