import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {refreshTooltips} from '../app.ts';

/** A warning or error of the MDT string import, as ImportWarning and ImportError serialise themselves. */
export interface MdtStringNotice {
    category: string;
    message: string;
    data: {details?: string};
}

export class MdtStringNotices {
    declare notices: MdtStringNotice[];

    constructor(notices: MdtStringNotice[]) {
        this.notices = notices;
    }

    getHandlebarsTemplate(): string {
        console.error(`Implement getHandlebarsTemplate function!`);
        return undefined!;
    }

    /**
     * Renders the passed warnings to a target div element
     */
    render($targetElement: JQuery) {
        let warningsTemplate = Handlebars.templates[this.getHandlebarsTemplate()];

        let noticesData = $.extend({}, getHandlebarsDefaultVariables(), {
            notices: [] as {category: string, message: string, details: string}[]
        });

        // construct the handlebars data
        for (let i = 0; i < this.notices.length; i++) {
            let notice = this.notices[i];

            noticesData.notices.push({
                category: notice.category,
                message: notice.message,
                details: notice.data.hasOwnProperty('details') ? notice.data.details! : ''
            });
        }

        // Assign the template data to the div
        $targetElement.html(warningsTemplate(noticesData));

        refreshTooltips();
    }
}
