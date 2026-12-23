import {SearchFilterInputText} from './filterinputtext.ts';

export class SearchFilterTitle extends SearchFilterInputText {
    getFilterHeaderText() {
        return lang.get('js.filter_input_title_header').replace(':value', this.getValue());
    }
}
