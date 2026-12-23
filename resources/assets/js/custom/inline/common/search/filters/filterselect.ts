import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterSelect extends SearchFilterInput<string[]> {
    declare passThroughValue: string;

    getPassThroughValue(): string[] {
        // Ensure that empty values are ignored
        if(typeof this.passThroughValue === 'object') {
            console.error(`Pass through value is not a string:`, this.passThroughValue, this.selector);
        }

        return this.passThroughValue.split(',').filter(item => item.length > 0).map(item => item.trim());
    }

    setValue(value: string) {
        if (this.passThrough) {
            this.passThroughValue = value;
        } else {
            let split = value.split(',');

            $(this.selector).val(split);
        }
    }
}
