import {DungeonMap} from './dungeonmap.ts';
import {handlebarsAffixGroupsParse} from './inline/common/handlebars/affixgroups.ts';
import {handlebarsGroupSetupParse} from './inline/common/handlebars/groupsetup.ts';
import {handlebarsRouteAttributesParse} from './inline/common/handlebars/routeattributes.ts';
import {initDataTable} from './inline/datatable.ts';
import {InlineManager} from './inline/inlinemanager.ts';
import {guardedAjaxClick, refreshTooltips, showErrorNotification, showSuccessNotification} from './inline/layouts/app.ts';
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
    handlebarsAffixGroupsParse,
    handlebarsGroupSetupParse,
    handlebarsRouteAttributesParse,
    initDataTable,
    refreshTooltips,
    showErrorNotification,
    showSuccessNotification,
    slugify,
});
