import {DungeonMap} from './dungeonmap.js';
import {InlineManager} from './inline/inlinemanager.js';
import {guardedAjaxClick, refreshTooltips, showErrorNotification, showSuccessNotification} from './inline/layouts/app.js';
import {StateManager} from './statemanager.ts';
import {copyToClipboard, getHandlebarsDefaultVariables, slugify} from './util.ts';

/**
 * The custom/ names Blade templates call from inline <script> blocks and on*="" attributes. Blade
 * reaches custom/ only through this list: scripts/build/inline-registry.test.mjs fails when a Blade
 * file uses a custom/ top-level name that is missing here.
 */
Object.assign(window, {
    DungeonMap,
    InlineManager,
    StateManager,
    copyToClipboard,
    getHandlebarsDefaultVariables,
    guardedAjaxClick,
    refreshTooltips,
    showErrorNotification,
    showSuccessNotification,
    slugify,
});
