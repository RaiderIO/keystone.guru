import {ajaxRequest, type AjaxRequestOptions} from '../../../ajaxrequest.ts';

export interface SearchHandlerOptions {
    loaderFn?: (isLoading: boolean, response: string | null, jqXHR?: JQuery.jqXHR | null) => void;
    loaderSelector?: string;
    searchUrl?: string;
    data?: Record<string, any>;
    offset?: number;
    limit?: number;
    showDataSourceSnackbar?: boolean;
}

export interface SearchHandlerSearchOptions {
    beforeSend?: () => void;
    success?: (html: any, textStatus: string, xhr: JQuery.jqXHR) => void;
    error?: (xhr: JQuery.jqXHR, textStatus: string) => void;
    complete?: () => void;
    resetOffset?: boolean;
}

export class SearchHandler<T extends SearchHandlerOptions = SearchHandlerOptions> {
    declare options: T;
    declare loading: boolean;
    declare _activeXhr: JQuery.jqXHR | null;

    constructor(options: T) {
        this.options = options;

        this.loading = false;
        this._activeXhr = null;
    }

    protected getSearchUrl(): string {
        return this.options.searchUrl ?? '';
    }

    protected getAjaxOptions(): AjaxRequestOptions {
        return {};
    }

    /**
     * @returns What is sent to the search url.
     */
    protected getRequestData(searchParams: SearchParams): Record<string, any> {
        return searchParams.params;
    }

    search(searchParams: SearchParams, options: SearchHandlerSearchOptions = {}) {
        console.assert(this instanceof SearchHandler, 'this was not a SearchHandler', this);
        console.assert(searchParams instanceof SearchParams, 'searchParams was not null or a SearchParams', searchParams);

        let self = this;

        if (self._activeXhr) {
            self._activeXhr.abort();
            self._activeXhr = null;
        }

        self._activeXhr = ajaxRequest($.extend({}, {
            type: 'GET',
            url: this.getSearchUrl(),
            dataType: 'html',
            data: this.getRequestData(searchParams),
            beforeSend: function () {
                self.loading = true;
                if (typeof self.options.loaderFn === 'function') {
                    self.options.loaderFn(true, null);
                } else if (typeof self.options.loaderSelector !== 'undefined') {
                    $(self.options.loaderSelector).show();
                }

                if (options.hasOwnProperty('beforeSend')) {
                    options.beforeSend!();
                }
            },
            success: function (html: any, textStatus: string, xhr: JQuery.jqXHR) {
                if (options.hasOwnProperty('success')) {
                    options.success!(html, textStatus, xhr);
                }
            },
            error: function (xhr: JQuery.jqXHR, textStatus: string) {
                if (textStatus !== 'abort' && options.hasOwnProperty('error')) {
                    options.error!(xhr, textStatus);
                }
            },
            complete: function (jqXHR: JQuery.jqXHR, textStatus: string) {
                self._activeXhr = null;
                self.loading = false;

                if (textStatus !== 'abort') {
                    if (typeof self.options.loaderFn === 'function') {
                        self.options.loaderFn(false, jqXHR.responseText, jqXHR);
                    } else if (typeof self.options.loaderSelector !== 'undefined') {
                        $(self.options.loaderSelector).hide();
                    }
                }

                if (options.hasOwnProperty('complete')) {
                    options.complete!();
                }
            }
        }, this.getAjaxOptions()));
    }
}
