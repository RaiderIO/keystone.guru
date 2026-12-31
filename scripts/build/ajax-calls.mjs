/** The only file that may call `$.ajax()`. */
const HELPER_FILE = 'resources/assets/js/custom/ajaxrequest.ts';

/**
 * Files that may still call `$.ajax()` directly. Every other file sends its requests with ajaxRequest(). A path may be
 * missing or have no call left: open pull requests add and remove these files.
 */
export const AJAX_CALL_EXEMPTIONS = new Set([
    // Holds guardedAjaxClick() and the $.ajaxSetup() defaults
    'resources/assets/js/custom/inline/layouts/app.ts',
    // Still to be converted
    'resources/assets/js/custom/echo/messagehandler/listen/models/arrow/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/brushline/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/maptext/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/path/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/polygon/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/polylinechangedhandler.ts',
    'resources/assets/js/custom/inline/common/forms/mdtimport.ts',
    'resources/assets/js/custom/inline/common/maps/editsidebar/settingstabmap.ts',
    'resources/assets/js/custom/inline/common/maps/map.ts',
    'resources/assets/js/custom/inline/common/modal/mdtimportoverwrite.ts',
    'resources/assets/js/custom/inline/dungeonroute/table.ts',
    'resources/assets/js/custom/inline/team/edit.ts',
    'resources/assets/js/custom/inline/team/edittabs/lineups.ts',
    'resources/assets/js/custom/inline/team/edittabs/overview.ts',
    'resources/assets/js/custom/inline/team/edittabs/runsheet.ts',
    'resources/views/admin/tools/npc/managespellvisibility.blade.php',
]);

/** Files that may still hold an `/ajax/` url. Every other file gets its urls through the Inline Code options. */
export const AJAX_URL_EXEMPTIONS = new Set([
    // The map, its models and its map object groups have no Inline Code options
    'resources/assets/js/custom/echo/messagehandler/listen/models/arrow/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/brushline/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/maptext/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/path/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/polygon/changed.ts',
    'resources/assets/js/custom/echo/messagehandler/listen/models/polylinechangedhandler.ts',
    'resources/assets/js/custom/mapcontext/livesessionstatemanager.ts',
    'resources/assets/js/custom/mapobjectgroups/killzonemapobjectgroup.ts',
    'resources/assets/js/custom/mapobjectgroups/killzonepathmapobjectgroup.ts',
    'resources/assets/js/custom/mapobjectgroups/walkgraphmapobjectgroup.ts',
    'resources/assets/js/custom/mapstate/enemyselection/selectkillzoneenemyselectionoverpull.ts',
    'resources/assets/js/custom/models/enemy.ts',
    'resources/assets/js/custom/models/mapobject.ts',
    'resources/assets/js/custom/statemanager.ts',
    // Still to be converted
    'resources/assets/js/custom/inline/common/forms/mdtimport.ts',
    'resources/assets/js/custom/inline/common/maps/editsidebar/settingstabmap.ts',
    'resources/assets/js/custom/inline/common/maps/editsidebar/settingstabpull.ts',
    'resources/assets/js/custom/inline/common/maps/map.ts',
    'resources/assets/js/custom/inline/common/tag/tagmanager.ts',
    'resources/assets/js/custom/inline/dungeonroute/discover/thumbnailrefresh.ts',
    'resources/assets/js/custom/inline/dungeonroute/table.ts',
    'resources/assets/js/custom/inline/dungeonroute/tabletags.ts',
    'resources/assets/js/custom/inline/dungeonroute/tableteam.ts',
    'resources/assets/js/custom/inline/profile/edit.ts',
    'resources/assets/js/custom/inline/team/edit.ts',
    'resources/views/admin/tools/npc/managespellvisibility.blade.php',
    'resources/views/team/edittabs/routes.blade.php',
]);

const AJAX_CALL = /\$\.ajax\s*\(/g;
const AJAX_URL = /["'`}]\/ajax\//g;

/**
 * @param {{file: string, content: string}[]} sources
 * @param {RegExp} pattern
 * @returns {{file: string, line: number}[]}
 */
function findMatches(sources, pattern) {
    return sources.flatMap(({file, content}) => [...content.matchAll(pattern)].map(({index}) => ({
        file,
        line: content.slice(0, index).split('\n').length,
    })));
}

/**
 * Finds the `$.ajax()` calls outside the helper and the hard-coded `/ajax/` urls that no exemption covers.
 *
 * @param {{file: string, content: string}[]} sources Front-end sources and Blade views, without tests.
 * @returns {string[]} One message per violation.
 */
export function findAjaxViolations(sources) {
    return [
        ...findMatches(sources, AJAX_CALL)
            .filter(({file}) => file !== HELPER_FILE && !AJAX_CALL_EXEMPTIONS.has(file))
            .map(({file, line}) => `${file}:${line} calls $.ajax(), use ajaxRequest() of custom/ajaxrequest.ts`),
        ...findMatches(sources, AJAX_URL)
            .filter(({file}) => !AJAX_URL_EXEMPTIONS.has(file))
            .map(({file, line}) => `${file}:${line} has a hard-coded /ajax/ url, pass it as an Inline Code option made with route()`),
    ];
}
