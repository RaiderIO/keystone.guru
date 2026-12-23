import {SearchFilterInput} from './filterinput.ts';

/**
 * An input or select that searches again as soon as its value changes. SearchFilterInput itself binds nothing, so a
 * control registered as one is restored from the URL but sits inert until something else asks for a search.
 */
export class SearchFilterInputChange extends SearchFilterInput {
    activate() {
        super.activate();

        let self = this;

        $(this.selector).on('change', function () {
            self.onChange();
        });
    }
}
