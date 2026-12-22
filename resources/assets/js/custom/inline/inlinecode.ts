import {Signalable} from '../signalable.ts';

/** What a Blade view passes to common.general.inline; every class narrows it to the keys it reads. */
export interface InlineCodeOptions {
    /** Blade paths that must be activated first. */
    dependencies?: string[];
    /** Inline code ids that must be activated first. */
    dependenciesById?: string[];

    [key: string]: any;
}

export class InlineCode {

    declare id: string;
    declare bladePath: string;
    declare options: InlineCodeOptions;
    declare _activated: boolean;

    /** Only CommonTagTagManager leaves out the path and the options. */
    constructor(id: string, bladePath?: string, options?: InlineCodeOptions) {
        this.id = id;
        this.bladePath = bladePath!;
        this.options = options!;

        this._activated = false;
    }

    /**
     * Checks if activate() has been called already.
     */
    isActivated(): boolean {
        return this._activated;
    }

    activate() {
        this._activated = true;
    }

    /**
     * Cleans up the inline code (though this is not called anywhere just yet).
     */
    cleanup() {
        Signalable.unregisterAll(this);
    }
}
