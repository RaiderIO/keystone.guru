import {MdtStringNotices} from './stringnotices.js';

export class MdtStringNoticesErrors extends MdtStringNotices {
    /**
     * @return {String}
     */
    getHandlebarsTemplate() {
        return 'import_string_errors_template';
    }
}
