import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {SearchHandler} from './searchhandler.ts';
import type {SearchHandlerOptions} from './searchhandler.ts';

export class SearchHandlerHeatmap extends SearchHandler {
    constructor(options: SearchHandlerOptions) {
        let currentSnackbarId: string | null = null;
        super($.extend({}, {
            // Called as a method of the merged options
            loaderFn: function (this: SearchHandlerOptions, isLoading: boolean, response: string | null, jqXHR: JQuery.jqXHR | null = null) {
                let state = getState();

                state.removeSnackbar(currentSnackbarId!);

                // jQuery already parsed a successful response; parsing a large response again costs as much as the first time
                let json = jqXHR?.responseJSON ?? JSON.parse(response!);
                let data: Record<string, any> = $.extend({}, getHandlebarsDefaultVariables());
                let template = null;
                if (isLoading) {
                    template = Handlebars.templates['map_heatmapsearch_loader'];
                } else if (json === null || json.hasOwnProperty('message')) {
                    template = Handlebars.templates['map_heatmapsearch_error_loading_data'];
                    if (json !== null && json.hasOwnProperty('message') && json.message === 'Invalid response from Raider.IO API') {
                        // Raider.IO answers a season it has no data of with the same error as a search over too many runs
                        data.error = lang.get(this.isPastSeason ? 'js.no_data_for_season_label' : 'js.too_much_data_label');
                    } else {
                        data.error = lang.get('js.error_loading_data_label');
                    }
                } else if (typeof this.showDataSourceSnackbar === 'undefined' || this.showDataSourceSnackbar) {
                    template = Handlebars.templates['map_heatmapsearch_run_count'];
                    data.run_count = lang.get('js.run_count_label', {
                        count: json.run_count
                    });
                }

                if (typeof template === 'function') {
                    currentSnackbarId = getState().addSnackbar(
                        template(data), {
                            compact: true
                        }
                    );
                }
            }
        }, options));
    }

    protected getSearchUrl(): string {
        console.assert(this instanceof SearchHandlerHeatmap, 'this is not a SearchHandlerHeatmap', this);
        return `/ajax/heatmap/data`;
    }

    protected getAjaxOptions(): JQuery.AjaxSettings {
        return {
            type: 'GET',
            dataType: 'json'
        };
    }
}
