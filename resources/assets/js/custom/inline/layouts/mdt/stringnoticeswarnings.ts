import {MdtStringNotices} from './stringnotices.ts';

export class MdtStringNoticesWarnings extends MdtStringNotices {
    /**
     * @return {String}
     */
    getHandlebarsTemplate() {
        return 'import_string_warnings_template';
    }
}
