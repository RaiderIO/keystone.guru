import type {SearchHandlerOptions} from './searchhandler.ts';
import {SearchHandlerDungeonRoute} from './searchhandlerdungeonroute.ts';

export class SearchHandlerDungeonRouteCategory extends SearchHandlerDungeonRoute {
    declare category: string;

    constructor(targetContainerSelector: string, loadMoreSelector: string, category: string, options: SearchHandlerOptions) {
        super(targetContainerSelector, loadMoreSelector, options);

        this.category = category;
    }

    protected getSearchUrl(): string {
        return `/ajax/search/${this.category}`;
    }
}
