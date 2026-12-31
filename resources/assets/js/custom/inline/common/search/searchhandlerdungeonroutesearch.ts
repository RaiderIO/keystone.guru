import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {SearchHandler} from './searchhandler.ts';
import type {SearchHandlerOptions} from './searchhandler.ts';
import type {AjaxRequestOptions} from '../../../ajaxrequest.ts';

export class SearchHandlerDungeonRouteSearch extends SearchHandler {
    constructor(options: SearchHandlerOptions) {
        let currentSnackbarId: string | null = null;
        super($.extend({}, {
            loaderFn: function (isLoading: boolean, response: string | null) {
                let state = getState();

                state.removeSnackbar(currentSnackbarId!);

                let data = $.extend({}, getHandlebarsDefaultVariables());
                let template = null;
                if (isLoading) {
                    template = Handlebars.templates['map_heatmapsearch_loader'];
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

    protected getAjaxOptions(): AjaxRequestOptions {
        return {
            type: 'POST',
            dataType: 'json'
        };
    }
}
