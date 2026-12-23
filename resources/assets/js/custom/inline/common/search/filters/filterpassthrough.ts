import {SearchFilter} from './filter.ts';
import type {SearchFilterOptions} from './filter.ts';

export class SearchFilterPassThrough extends SearchFilter
{
    declare value: string | number;

    constructor(options: SearchFilterOptions = {}) {
        super(null, null, options);

        this.value = '';
    }

    getValue(): string | number {
        return this.value;
    }

    setValue(value: string | number) {
        this.value = value;
    }
}
