import type {SearchFilterOptions} from './filter.ts';
import {SearchFilterInput} from './filterinput.ts';

export class SearchFilterRadio extends SearchFilterInput {
    declare containerSelector: string;

    constructor(containerSelector: string, selector: string, onChange: () => void, options: SearchFilterOptions = {}) {
        super(selector, onChange, options);

        this.containerSelector = containerSelector;
    }

    activate() {
        super.activate();

        let self = this;

        if (!this.passThrough) {
            $(this.selector).off('change').on('change', function () {
                self.onChange();
            });
        }
    }

    getValue(): string {
        if (this.passThrough) {
            return super.getValue();
        } else {
            return $(`${this.selector}:checked`).val() as string;
        }
    }

    setValue(value: string) {
        if (this.passThrough) {
            super.setValue(value);
        } else {
            // Check the new button; the btn-check CSS styles its label automatically
            let $radioButton = $(`${this.selector}.${value}`);
            // If radio button is not checked already
            if (!$radioButton.is(':checked')) {
                $radioButton.prop('checked', true);
            }
        }
    }
}
