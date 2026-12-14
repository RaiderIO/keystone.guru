// @ts-nocheck
class SearchHandler {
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
     * @param {{}} options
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

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {SearchHandler});
}
