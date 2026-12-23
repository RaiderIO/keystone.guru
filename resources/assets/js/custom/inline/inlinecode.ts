import {Signalable} from '../signalable.ts';

/** What inlinemanager.ts reads itself; each class names the keys that it reads in an options type of its own. */
export interface InlineCodeOptions {
    /** Blade paths that must be activated first. */
    dependencies?: string[];
    /** Inline code ids that must be activated first. */
    dependenciesById?: string[];
}

export class InlineCode {

    declare id: string;
    declare bladePath: string;
    /** A class that does not declare its own type reads `any`: scripts/build/inline-options.mjs refuses that. */
    declare options: Record<string, any>;
    declare _activated: boolean;

    constructor(id: string, bladePath: string, options: Record<string, any>) {
        this.id = id;
        this.bladePath = bladePath;
        this.options = options;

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
