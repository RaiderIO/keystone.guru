export const MAX_INLINE_SCRIPT_LINES = 20;

/** Views that may hold a longer script. Every other view keeps its script in an Inline Code class. */
export const INLINE_SCRIPT_LENGTH_EXEMPTIONS = new Set([
    // Runs in the <head>, before any of the bundles is loaded
    'resources/views/common/thirdparty/sentry/browser.blade.php',
    // A published page of the l5-swagger package, which does not load our bundles
    'resources/views/vendor/l5-swagger/index.blade.php',
    // Still to be moved
    'resources/views/admin/tools/npc/managespellvisibility.blade.php',
    'resources/views/common/thirdparty/nitropay/adunit.blade.php',
    'resources/views/profile/edit.blade.php',
]);

const SCRIPT_BLOCK = /<script\b[^>]*>(.*?)<\/script>/gs;

/**
 * Finds the `<script>` blocks of the given Blade sources that have more lines than a view may hold. Empty lines at the
 * start and the end of a block do not count.
 *
 * @param {{file: string, content: string}[]} bladeSources
 * @returns {{file: string, line: number, lines: number}[]}
 */
export function findLongInlineScripts(bladeSources) {
    return bladeSources.flatMap(({file, content}) => [...content.matchAll(SCRIPT_BLOCK)].map(({index, 1: script}) => ({
        file,
        line: content.slice(0, index).split('\n').length,
        lines: script.trim().split('\n').length,
    }))).filter(({lines}) => lines > MAX_INLINE_SCRIPT_LINES);
}
