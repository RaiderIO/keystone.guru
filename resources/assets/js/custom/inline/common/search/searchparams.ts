export class SearchParams {
    declare filters: Record<string, SearchFilter>;
    declare params: Record<string, any>;

    /**
     * @param filters Keyed by filter name
     */
    constructor(filters: Record<string, SearchFilter> | SearchFilter[], queryParameters: Record<string, any> = {}) {
        this.filters = filters as Record<string, SearchFilter>;

        this.params = {};
        this.addQueryParameters(queryParameters);

        for (let name in this.filters) {
            if (this.filters.hasOwnProperty(name)) {
                let filter = this.filters[name];

                if (!filter.isEnabled()) {
                    continue;
                }

                let paramsOverride = filter.getParamsOverride();
                if (paramsOverride !== null && paramsOverride.length !== null) {
                    for (let key in paramsOverride) {
                        // A value equal to its own default is only dropped when it wasn't explicitly asked for -
                        // otherwise an explicit ?minMythicLevel=2 vanishes from the URL just because 2 also
                        // happens to be that filter's default (#3837).
                        if (paramsOverride.hasOwnProperty(key) &&
                            (filter.hasExplicitValueOverride(key) || paramsOverride[key] !== filter.getDefaultValueOverride(key))) {
                            this.params[key] = paramsOverride[key];
                        }
                    }
                } else {
                    let value = filter.getValue();
                    // Prevent sending empty strings
                    if (value !== null && value !== '' && (typeof value !== 'object' || value.length > 0)) {
                        if (filter.options.array) {
                            this.params[`${name}[]`] = value;
                        } else {
                            this.params[name] = filter.options.csv && typeof value === 'object' ? value.join(',') : value;
                        }
                    }
                }
            }
        }
    }

    addQueryParameters(queryParameters: Record<string, any> = {}) {
        this.params = $.extend(this.params, queryParameters);
    }

    equals(searchParams: SearchParams): boolean {
        return searchParams instanceof SearchParams &&
            (JSON.stringify(searchParams.params) === JSON.stringify(this.params));
    }
}
