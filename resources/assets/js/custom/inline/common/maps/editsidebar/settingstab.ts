import {Signalable} from '../../../../signalable.ts';

/** The options of the page's inline code, which hands them on; each tab names the ones it reads. */
export type SettingsTabOptions = Record<string, any>;

export class SettingsTab extends Signalable {

    declare options: SettingsTabOptions;

    constructor(options: SettingsTabOptions) {
        super();

        this.options = options;
    }

    activate() {

    }
}