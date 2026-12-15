import {MdtStringNotices} from './stringnotices.js';

export class MdtStringNoticesWarnings extends MdtStringNotices {
    /**
     * @return {String}
     */
    getHandlebarsTemplate() {
        return 'import_string_warnings_template';
    }
}
