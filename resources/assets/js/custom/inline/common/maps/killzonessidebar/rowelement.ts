import {Signalable} from '../../../../signalable.ts';
import {getHandlebarsDefaultVariables} from '../../../../util.ts';

export class RowElement extends Signalable {

    declare killZonesSidebar: CommonMapsKillZonesSidebar;
    declare handlebarsTemplate: string;
    declare map: DungeonMap;
    declare $visual: JQuery | null;

    constructor(killZonesSidebar: CommonMapsKillZonesSidebar, handlebarsTemplate: string) {
        super();

        this.killZonesSidebar = killZonesSidebar;
        this.handlebarsTemplate = handlebarsTemplate;
        // Shortcut
        this.map = this.killZonesSidebar.map!;

        this.$visual = null;
    }

    /**
     *
     * @protected
     */
    _getTemplateData(): Record<string, any> {
        return {};
    }

    getVisual(): JQuery | null {
        return this.$visual;
    }

    /**
     *
     */
    updateText() {

    }

    /**
     *
     */
    refresh() {

    }

    render($targetContainer: JQuery, $after: JQuery | null = null) {
        if ($after !== null) {
            console.assert($($after.parent()).attr('id') === $targetContainer.attr('id'), '$after parent must be the target container!', this);
        }

        // Build the handlebars template
        let template = Handlebars.templates[this.handlebarsTemplate];

        let data = $.extend({}, getHandlebarsDefaultVariables(), this._getTemplateData());

        // Render the element into the sidebar
        this.$visual = $(template(data));

        if ($after === null) {
            $targetContainer.append(this.$visual);
        } else {
            $after.after(this.$visual);
        }
    }

    renderBefore($beforeElement: JQuery) {
        // Build the handlebars template
        let template = Handlebars.templates[this.handlebarsTemplate];

        let data = $.extend({}, getHandlebarsDefaultVariables(), this._getTemplateData());

        $(template(data)).insertBefore($beforeElement);
    }

    remove() {

    }
}
