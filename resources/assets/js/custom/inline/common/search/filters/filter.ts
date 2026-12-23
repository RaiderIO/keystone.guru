export interface SearchFilterOptions {
    /** Sent as `name[]`, once per value. */
    array?: boolean;
    /** Several values are sent as one comma separated string. */
    csv?: boolean;
    passThrough?: boolean;
}

export class SearchFilter {
    /** Null when the filter is not tied to one element. */
    declare selector: string | null;
    /** Null for a filter that never starts a search itself. */
    declare onChange: (() => void) | null;
    declare options: SearchFilterOptions;
    declare enabled: boolean;
    declare explicitValueOverrides: Record<string, boolean>;

    constructor(selector: string | null, onChange: (() => void) | null, options: SearchFilterOptions = {}) {
        this.selector = selector;
        this.onChange = onChange;
        this.options = options;
        this.enabled = true;
        // Names of the params override keys that were explicitly restored from the URL - see markValueOverrideExplicit()
        this.explicitValueOverrides = {};
    }

    activate() {

    }

    toggle(enabled: boolean) {
        this.enabled = enabled;
    }

    isEnabled(): boolean {
        return this.enabled;
    }

    getFilterHeaderText(): string | void {

    }

    getFilterHeaderHtml(): string {
        let template = Handlebars.templates['search_filter_active_badge_template'];

        return template({
            text: this.getFilterHeaderText()
        });
    }

    /**
     * @returns A string for most filters; an array for the multi-selects.
     */
    getValue(): any {

    }

    getDefaultValue(): string | string[] {
        return '';
    }

    setValue(value: any) {

    }

    /**
     * Allows you to override the params that are sent to the server - instead of being hard coded
     * to name => value.
     */
    getParamsOverride(): Record<string, any> | null {
        return null;
    }

    /**
     * Called whenever we have a params override, and we want to restore a value based on the URL params that were overridden
     */
    setValueOverride(name: string, value: string) {

    }

    getDefaultValueOverride(name: string): number | null {
        return null;
    }

    /**
     * Marks a params override key as having been set explicitly (rather than being left at its default).
     *
     * A value that happens to equal its own default is otherwise indistinguishable from "not set" and would be
     * dropped from the URL again on the next search - which silently truncates a shared/embedded link (#3837).
     */
    markValueOverrideExplicit(name: string) {
        this.explicitValueOverrides[name] = true;
    }

    hasExplicitValueOverride(name: string): boolean {
        return this.explicitValueOverrides.hasOwnProperty(name);
    }
}
