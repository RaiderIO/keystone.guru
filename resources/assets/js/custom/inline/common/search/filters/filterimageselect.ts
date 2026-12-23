import {SearchFilter} from './filter.ts';
import type {SearchFilterOptions} from './filter.ts';

export class SearchFilterImageSelect extends SearchFilter {
    declare selector: string;
    declare onChange: () => void;
    declare passThrough: boolean;
    declare passThroughValue: string;

    constructor(selector: string, onChange: () => void, options: SearchFilterOptions = {}) {
        super(selector, onChange, options);

        // Passthrough disables reading/writing from the DOM element, and instead uses an internal variable
        this.passThrough = options.hasOwnProperty('passThrough') ? options.passThrough! : false;
        this.passThroughValue = '';
    }

    activate() {
        super.activate();

        let self = this;

        if (!this.passThrough) {
            $(this.selector).unbind('click').bind('click', function () {
                $(this).toggleClass('selected');

                self.onChange();
            });
        }
    }

    getValue(): (string | number)[] {
        if (this.passThrough) {
            return this.passThroughValue.split(',').filter(item => item.length > 0).map(item => item.trim());
        } else {
            let ids: number[] = [];

            $(`${this.selector}.selected`).each(function (index, element) {
                ids.push($(element).data('id'));
            });

            return ids;
        }
    }

    setValue(value: string) {
        if (this.passThrough) {
            this.passThroughValue = value;
        } else {
            $(`${this.selector}`).removeClass('selected');

            let split = value.split(',');

            for (let index in split) {
                if (split.hasOwnProperty(index)) {
                    $(`${this.selector}[data-id='${split[index]}']`).addClass('selected');
                }
            }
        }
    }

    setPassThrough(value: boolean) {
        this.passThrough = value;
    }
}
