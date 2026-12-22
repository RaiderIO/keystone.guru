import {MdtStringNotices} from './stringnotices.ts';

export class MdtStringNoticesErrors extends MdtStringNotices {
    getHandlebarsTemplate(): string {
        return 'import_string_errors_template';
    }
}
