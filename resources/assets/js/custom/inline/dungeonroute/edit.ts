import {SettingsTabRoute} from '../common/maps/editsidebar/settingstabroute.js';
import {InlineCode} from '../inlinecode.ts';

export interface DungeonRouteEditOptions {
    dungeonroute: {level_min: number, level_max: number};
    levelMin: number;
    levelMax: number;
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

        this.settingsTabRoute.activate();
    }
}
