import {SettingsTabRoute} from '../common/maps/editsidebar/settingstabroute.js';
import {InlineCode} from '../inlinecode.ts';

export interface DungeonRouteEditOptions {
    /** Absent on the embed page, which passes no options at all. */
    dungeonroute?: {level_min: number, level_max: number};
    levelMin?: number;
    levelMax?: number;
    noUI?: boolean;
}

export class DungeonRouteEdit extends InlineCode {
    declare options: DungeonRouteEditOptions;
    declare settingsTabRoute: SettingsTabRoute;

    constructor(id: string, bladePath: string, options: DungeonRouteEditOptions) {
        super(id, bladePath, options);


        this.settingsTabRoute = new SettingsTabRoute(options);
    }

    activate() {
        super.activate();

        if (!this.options.noUI) {
            this.settingsTabRoute.activate();
        }
    }
}
