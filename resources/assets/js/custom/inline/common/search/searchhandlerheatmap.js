// @ts-nocheck
class SearchHandlerHeatmap extends SearchHandler {
    constructor(options) {
        let currentSnackbarId = null;
        super($.extend({}, {
            loaderFn: function (isLoading, response, jqXHR = null) {
                let state = getState();

                state.removeSnackbar(currentSnackbarId);

                // jQuery already parsed a successful response; parsing a large response again costs as much as the first time
                let json = jqXHR?.responseJSON ?? JSON.parse(response);
                let data = $.extend({}, getHandlebarsDefaultVariables());
                let template = null;
                if (isLoading) {
                    template = Handlebars.templates['map_heatmapsearch_loader'];
                } else if (json === null || json.hasOwnProperty('message')) {
                    template = Handlebars.templates['map_heatmapsearch_error_loading_data'];
                    if (json !== null && json.hasOwnProperty('message') && json.message === 'Invalid response from Raider.IO API') {
                        data.error = lang.get('js.too_much_data_label');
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

    getSearchUrl() {
        console.assert(this instanceof SearchHandlerHeatmap, 'this is not a SearchHandlerHeatmap', this);
        return `/ajax/heatmap/data`;
    }

    getAjaxOptions() {
        return {
            type: 'GET',
            dataType: 'json'
        };
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {SearchHandlerHeatmap});
}
