/**
 * Subclasses read further keys of their own.
 * @typedef {{
 *     loaderFn?: (isLoading: boolean, response: any, jqXHR?: any) => void,
 *     loaderSelector?: string,
 *     data?: Object,
 *     offset?: Number,
 *     limit?: Number,
 *     showDataSourceSnackbar?: boolean,
 *     [key: string]: any,
 * }} SearchHandlerOptions
 */

/**
 @typedef {Object} SearchHandlerSearchOptions
 @property {() => void} [beforeSend]
 @property {(html: any, textStatus: string, xhr: any) => void} [success]
 @property {(xhr: any, textStatus: string) => void} [error]
 @property {() => void} [complete]
 @property {boolean} [resetOffset]
 */

export class SearchHandler {
    /**
     * @param {SearchHandlerOptions} options
     */
    constructor(options) {
        this.options = options;

        this.loading = false;
        this._activeXhr = null;
    }

    /**
     *
     * @protected
     */
    getSearchUrl() {
        return ``;
    }

    /**
     *
     * @protected
     */
    getAjaxOptions() {
        return {};
    }

    /**
     * @param {SearchParams} searchParams
     * @returns {Object} What is sent to the search url.
     * @protected
     */
    getRequestData(searchParams) {
        return searchParams.params;
    }

    /**
     *
     * @param {SearchParams} searchParams
     * @param {SearchHandlerSearchOptions} options
     */
    search(searchParams, options = {}) {
        console.assert(this instanceof SearchHandler, 'this was not a SearchHandler', this);
        console.assert(searchParams instanceof SearchParams, 'searchParams was not null or a SearchParams', searchParams);

        let self = this;

        if (self._activeXhr) {
            self._activeXhr.abort();
            self._activeXhr = null;
        }

        self._activeXhr = $.ajax($.extend({}, {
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
                    options.beforeSend();
                }
            },
            success: function (html, textStatus, xhr) {
                if (options.hasOwnProperty('success')) {
                    options.success(html, textStatus, xhr);
                }
            },
            error: function (xhr, textStatus) {
                if (textStatus !== 'abort' && options.hasOwnProperty('error')) {
                    options.error(xhr, textStatus);
                }
            },
            complete: function (jqXHR, textStatus) {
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
                    options.complete();
                }
            }
        }, this.getAjaxOptions()));
    }
}
