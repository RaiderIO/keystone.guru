import {InlineCode} from '../../inlinecode.ts';
import type {SidebarNavigationOptions} from './sidebarnavigation.ts';

export class CommonMapsAdminEditSidebar extends InlineCode {
    declare options: SidebarNavigationOptions;
    declare sidebar: SidebarNavigation;

    constructor(id: string, bladePath: string, options: SidebarNavigationOptions) {
        super(id, bladePath, options);

        this.sidebar = new SidebarNavigation(options);
    }

    activate() {
        super.activate();

        this.sidebar.activate();
    }


    cleanup() {
        super.cleanup();

        this.sidebar.cleanup();
    }
}
