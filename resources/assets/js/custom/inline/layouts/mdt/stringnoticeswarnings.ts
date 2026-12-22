import {MdtStringNotices} from './stringnotices.ts';

export class MdtStringNoticesWarnings extends MdtStringNotices {
    getHandlebarsTemplate(): string {
        return 'import_string_warnings_template';
    }
}
