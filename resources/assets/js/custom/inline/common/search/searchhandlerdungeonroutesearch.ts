import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {SearchHandler} from './searchhandler.ts';
import type {SearchHandlerOptions} from './searchhandler.ts';

export interface SearchHandlerDungeonRouteSearchOptions extends SearchHandlerOptions {
    /** Key of the game version. */
    gameVersion: string;
    /** Slug of the dungeon. */
    dungeon: string;
}

export class SearchHandlerDungeonRouteSearch extends SearchHandler {
    declare options: SearchHandlerDungeonRouteSearchOptions;

    constructor(options: SearchHandlerDungeonRouteSearchOptions) {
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

    protected getSearchUrl(): string {
        console.assert(this instanceof SearchHandlerDungeonRouteSearch, 'this is not a SearchHandlerDungeonRouteSearch', this);
        return `/ajax/dungeonroute/search/${this.options.gameVersion}/${this.options.dungeon}`;
    }

    protected getAjaxOptions(): JQuery.AjaxSettings {
        return {
            type: 'POST',
            dataType: 'json'
        };
    }
}
