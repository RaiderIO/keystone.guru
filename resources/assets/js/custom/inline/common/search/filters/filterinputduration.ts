import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterDuration extends SearchFilterInput {
    declare min: number;
    declare max: number;
    declare durationHandler: DurationHandler | null;

    constructor(selector: string, onChange: () => void, min: number, max: number) {
        super(selector, onChange);

        this.min = min;
        this.max = max;
        this.durationHandler = null;
        this.passThroughValue = `${min};${max}`;
    }

    activate() {
        super.activate();

        let self = this;

        // Level
        if (!this.passThrough) {
            (this.durationHandler = new DurationHandler(this.min, this.max)).apply(this.selector, {
                onFinish: function () {
                    self.onChange();
                }
            });
        }
    }

    getDefaultValue(): string {
        return `${this.min};${this.max}`;
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_duration_header')
            .replace(':value', this.getValue().replace(';', ' - '));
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

    getParamsOverride() {
        let split = this.getValue().split(';');

        // By default, include runs that go up to twice over time
        let minTimerFraction = 0;
        let maxTimerFraction = 2;

        let timer = getState().getMapContext().getMappingVersion().timer_max_seconds;
        if (timer > 0) {
            minTimerFraction = (Number(split[0]) * 60) / timer;
            maxTimerFraction = (Number(split[1]) * 60) / timer;
        }

        return {
            'minTimerFraction': minTimerFraction,
            'maxTimerFraction': maxTimerFraction,
        }
    }

    setValueOverride(name: string, value: string) {
        let split = this.getValue().split(';');

        let timer = getState().getMapContext().getMappingVersion().timer_max_seconds;
        let minutesValue = timer > 0 ? Math.floor(((value as unknown as number) * timer) / 60) : 0;

        if (name === 'minTimerFraction') {
            this.setValue(`${minutesValue};${split[1]}`);
        } else if (name === 'maxTimerFraction') {
            this.setValue(`${split[0]};${minutesValue}`);
        } else {
            console.error(`Invalid name ${name} for Duration filter override`);
        }
    }

    getDefaultValueOverride(name: string) {
        let result = 0;

        let timer = getState().getMapContext().getMappingVersion().timer_max_seconds;
        if (name === 'minTimerFraction') {
            result = (this.min * 60) / timer;
        } else if (name === 'maxTimerFraction') {
            result = (this.max * 60) / timer;
        } else {
            console.error(`Invalid name ${name} for Duration filter override`);
        }

        return result;
    }
}
