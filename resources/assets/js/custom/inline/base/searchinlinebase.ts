import {getQueryParams} from '../../util.ts';
import {InlineCode} from '../inlinecode.ts';

/** `object` lets a page pass options that share no key with this type. */
export type SearchInlineBaseOptions = object & {
    /** Absent when the page does not show the active filters. */
    currentFiltersSelector?: string;
};

export class SearchInlineBase extends InlineCode {

    declare options: SearchInlineBaseOptions;
    declare searchHandler: SearchHandler;
    declare _previousSearchParams: SearchParams | null;
    declare _writtenUrlParamNames: string[];
    declare filters: Record<string, SearchFilter>;

    constructor(searchHandler: SearchHandler, id: string, bladePath: string, options: SearchInlineBaseOptions) {
        super(id, bladePath, options);

        this.searchHandler = searchHandler;
        // Previous search params are used to prevent searching for the same thing multiple times for no reason
        this._previousSearchParams = null;
        // Every query param name we've written into the URL ourselves - see _updateUrl()
        this._writtenUrlParamNames = [];
        this.filters = {};
    }

    activate() {
        super.activate();

        // Init all filters
        for (let index in this.filters) {
            if (this.filters.hasOwnProperty(index)) {
                this.filters[index].activate();
            }
        }

        if (this._syncsWithUrl()) {
            // Set default values for the filters
            let queryParams = getQueryParams();

            // Restore URL -> filters values
            this._restoreFiltersFromQueryParams(queryParams);
        }
    }

    /**
     * A search that is only a part of its page (a drawer, a dialog) does not own the page's URL.
     *
     * @returns Whether the filters are restored from, and written to, the URL of the page.
     */
    protected _syncsWithUrl(): boolean {
        return true;
    }

    protected _restoreFiltersFromQueryParams(queryParams: Record<string, string>) {
        console.assert(this instanceof SearchInlineBase, 'this is not a SearchInlineBase!', this);

        for (let key in queryParams) {
            let filtersKey = key.replace('[]', '');
            let valueAssigned = false;

            // Check if we have a filter that claims this key by overriding it
            for (let filterKey in this.filters) {
                if (this.filters.hasOwnProperty(filterKey)) {
                    let filter = this.filters[filterKey];
                    let paramsOverride = filter.getParamsOverride();
                    // Check if this filter wants to claim this key
                    if (paramsOverride !== null && filter.getParamsOverride()!.hasOwnProperty(filtersKey)) {
                        // It does! Set the value
                        filter.setValueOverride(filtersKey, queryParams[key]);
                        // The URL asked for this value explicitly, so it must survive a round trip even when it
                        // happens to equal the filter's default (#3837)
                        filter.markValueOverrideExplicit(filtersKey);
                        valueAssigned = true;
                        break;
                    }
                }
            }

            if (!valueAssigned && queryParams.hasOwnProperty(key) && this.filters.hasOwnProperty(filtersKey)) {
                let value = queryParams[key];

                this.filters[filtersKey].setValue(value);
            }
        }
    }

    /**
     * Restores a multi select that a subclass sends along with its searches without registering it as a filter.
     */
    protected _restoreSelectFromQueryParams(selector: string, paramName: string) {
        let values = (getQueryParams()[paramName] ?? '').toString().split(',').filter((value) => value.length > 0);
        if (values.length === 0) {
            return;
        }

        let select = $<HTMLSelectElement>(selector)[0];
        if (!select) {
            return;
        }

        if (select.tomselect) {
            // Silent: activate() searches once on its own, and a change here would have it search twice
            select.tomselect.setValue(values, true);
        } else {
            $(select).val(values);
        }
    }

    protected _updateFilters() {
        console.assert(this instanceof SearchInlineBase, 'this is not a SearchInlineBase!', this);

        if (typeof this.options.currentFiltersSelector === 'undefined') {
            return;
        }

        let html = '';

        for (let index in this.filters) {
            if (this.filters.hasOwnProperty(index)) {
                let filter = this.filters[index];
                if (!filter.isEnabled()) {
                    continue;
                }

                let value = filter.getValue();

                if (value !== null &&
                    value !== '' &&
                    (typeof value !== 'object' || value.length > 0) &&
                    value !== filter.getDefaultValue()
                ) {
                    html += filter.getFilterHeaderHtml();
                }
            }
        }

        if (html.length === 0) {
            html = lang.get('js.filter_no_filters_active');
        }

        $(this.options.currentFiltersSelector).html(
            `<span class="me-2">${lang.get('js.filters')}:</span>${html}`
        )
    }

    /**
     * All query parameter names the filters of this search own - anything else in the URL belongs to someone else
     * and must be left alone by _updateUrl().
     *
     * Disabled filters are included on purpose: their params must be dropped from the URL, not preserved.
     */
    protected _getFilterParamNames(): string[] {
        console.assert(this instanceof SearchInlineBase, 'this is not a SearchInlineBase!', this);

        let names: string[] = [];

        for (let name in this.filters) {
            if (!this.filters.hasOwnProperty(name)) {
                continue;
            }

            let paramsOverride = this.filters[name].getParamsOverride();
            if (paramsOverride !== null) {
                names = names.concat(Object.keys(paramsOverride));
            } else {
                names.push(name);
                names.push(`${name}[]`);
            }
        }

        return names;
    }

    /**
     * Updates the URL according to the passed searchParams (so users can press F5 and be where they left off, ish)
     *
     * Query parameters that we don't own (embed display options such as defaultZoom or showHeader) are carried over
     * untouched - rebuilding the query string from the filters alone silently truncated shared embed URLs (#3837).
     *
     * "Ours" is everything the filters claim plus everything a previous call wrote: a param the caller injected
     * through `queryParameters` (npc_id on the enemy failures search) would otherwise be preserved forever once it
     * had been written, even after the search stopped sending it.
     */
    protected _updateUrl(searchParams: SearchParams, blacklist: string[] = []) {
        console.assert(this instanceof SearchInlineBase, 'this is not a SearchInlineBase!', this);

        let urlParams: string[] = [];

        blacklist.push('offset');
        blacklist.push('limit');

        // Everything we're not responsible for stays exactly as it was
        let ownedParams = this._getFilterParamNames().concat(blacklist).concat(this._writtenUrlParamNames);
        let existingParams = getQueryParams();
        for (let index in existingParams) {
            if (existingParams.hasOwnProperty(index) && !ownedParams.includes(index) &&
                !searchParams.params.hasOwnProperty(index)) {
                // The key came out of getQueryParams() decoded, so it needs re-encoding just like the value
                urlParams.push(`${encodeURIComponent(index)}=${encodeURIComponent(existingParams[index])}`);
            }
        }

        for (let index in searchParams.params) {
            if (searchParams.params.hasOwnProperty(index) && !blacklist.includes(index)) {
                urlParams.push(`${index}=${encodeURIComponent(searchParams.params[index])}`);

                if (!this._writtenUrlParamNames.includes(index)) {
                    this._writtenUrlParamNames.push(index);
                }
            }
        }

        let newUrl = `?${urlParams.join('&')}`;

        // If it not just contains the question mark..
        if (newUrl.length > 1) {
            history.pushState({page: 1},
                newUrl,
                newUrl);
        }
    }

    /**
     * @param options Passed on to the search handler; a subclass may take a first parameter of its own.
     */
    protected _search(options: any = {}, queryParameters: Record<string, any> = {}, queryParametersUrlBlacklist: string[] = []) {
        console.assert(this instanceof SearchInlineBase, 'this is not a SearchInlineBase!', this);

        let searchParams = new SearchParams(this.filters, queryParameters);

        this._updateFilters();
        if (this._syncsWithUrl()) {
            this._updateUrl(searchParams, queryParametersUrlBlacklist);
        }

        // Only search if the search parameters have changed
        if (this._previousSearchParams === null || !this._previousSearchParams.equals(searchParams)) {
            this.searchHandler.search(searchParams, options);
        }

        this._previousSearchParams = searchParams;
    }
}
