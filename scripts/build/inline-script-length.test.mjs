// @vitest-environment node
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {readSources} from './inline-registry.mjs';
import {findLongInlineScripts, INLINE_SCRIPT_LENGTH_EXEMPTIONS, MAX_INLINE_SCRIPT_LINES} from './inline-script-length.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

/**
 * @param {number} lines
 */
function script(lines) {
    return `<script type="text/javascript">\n\n${Array(lines).fill('    call();').join('\n')}\n</script>`;
}

describe('findLongInlineScripts', () => {
    it('findLongInlineScripts_givenBlocksAroundTheLimit_returnsOnlyTheLongerOne', () => {
        const content = `<div></div>\n${script(MAX_INLINE_SCRIPT_LINES)}\n${script(MAX_INLINE_SCRIPT_LINES + 1)}`;

        const result = findLongInlineScripts([{file: 'a.blade.php', content}]);

        expect(result).toEqual([{
            file: 'a.blade.php',
            line: MAX_INLINE_SCRIPT_LINES + 5,
            lines: MAX_INLINE_SCRIPT_LINES + 1,
        }]);
    });

    it('findLongInlineScripts_givenRepository_findsNoneOutsideTheExemptions', () => {
        const bladeSources = readSources(rootDir, ['resources/views/**/*.blade.php']);

        const result = findLongInlineScripts(bladeSources).filter(({file}) => !INLINE_SCRIPT_LENGTH_EXEMPTIONS.has(file));

        expect(bladeSources.length).toBeGreaterThan(0);
        expect(
            result.map(({file, line, lines}) => `${file}:${line} has a script of ${lines} lines, move it to an Inline Code class`),
        ).toEqual([]);
    });
});
