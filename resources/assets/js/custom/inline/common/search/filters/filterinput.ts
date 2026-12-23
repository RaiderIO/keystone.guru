import {SearchFilter} from './filter.ts';
import type {SearchFilterOptions} from './filter.ts';

/**
 * TValue is what the control holds: a string, or an array for a multi-select.
 */
export class SearchFilterInput<TValue extends string | string[] = string> extends SearchFilter {
    declare selector: string;
    declare onChange: () => void;
    declare passThrough: boolean;
    declare passThroughValue: string | TValue;

    constructor(selector: string, onChange: () => void, options: SearchFilterOptions = {}) {
        super(selector, onChange, options);

        // Passthrough disables reading/writing from the DOM element, and instead uses an internal variable
        this.passThrough = options.hasOwnProperty('passThrough') ? options.passThrough! : false;
        this.passThroughValue = '';
    }

    getValue(): TValue {
        return this.passThrough ? this.getPassThroughValue() : $(this.selector).val() as TValue;
    }

    getPassThroughValue(): TValue {
        return this.passThroughValue as TValue;
    }

    setValue(value: string | TValue) {
        if (this.passThrough) {
            this.passThroughValue = value;
        } else {
            $(this.selector).val(value);
        }
    }

    setPassThrough(value: boolean) {
        this.passThrough = value;
    }
}
