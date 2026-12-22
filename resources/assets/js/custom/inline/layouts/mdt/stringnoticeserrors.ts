import {MdtStringNotices} from './stringnotices.ts';

export class MdtStringNoticesErrors extends MdtStringNotices {
    /**
     * @return {String}
     */
    getHandlebarsTemplate() {
        return 'import_string_errors_template';
    }
}
