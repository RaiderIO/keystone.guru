#!/usr/bin/env node
/**
 * Checks that the `// @ts-nocheck` baseline only shrinks: every file under resources/assets/js
 * that carries the pragma must be listed in resources/assets/js/types/ts-nocheck-baseline.txt, and
 * every listed file must still carry it, so a fixed file leaves the list in the same change.
 */
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import fg from 'fast-glob';

const PRAGMA = /^\s*\/\/\s*@ts-nocheck\b/m;

export const BASELINE_FILE = 'resources/assets/js/types/ts-nocheck-baseline.txt';

/**
 * @param {string[]} filesWithPragma Paths relative to the repository root.
 * @param {string[]} baseline Paths relative to the repository root.
 * @returns {{added: string[], stale: string[]}}
 */
export function compareBaseline(filesWithPragma, baseline) {
    const listed = new Set(baseline);
    const present = new Set(filesWithPragma);

    return {
        added: [...present].filter(file => !listed.has(file)).sort(),
        stale: [...listed].filter(file => !present.has(file)).sort(),
    };
}

/**
 * @param {string} content
 * @returns {string[]}
 */
export function parseBaseline(content) {
    return content.split('\n').map(line => line.trim()).filter(line => line !== '' && !line.startsWith('#'));
}

/**
 * @param {string} rootDir
 * @returns {string[]}
 */
export function findFilesWithPragma(rootDir) {
    return fg.sync('resources/assets/js/**/*.js', {cwd: rootDir, ignore: ['**/node_modules/**']})
        .filter(file => PRAGMA.test(fs.readFileSync(path.join(rootDir, file), 'utf8')));
}

function main() {
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
    const baseline = parseBaseline(fs.readFileSync(path.join(rootDir, BASELINE_FILE), 'utf8'));
    const {added, stale} = compareBaseline(findFilesWithPragma(rootDir), baseline);

    for (const file of added) {
        console.error(`${file}: new // @ts-nocheck. The baseline may only shrink; fix the type errors instead.`);
    }
    for (const file of stale) {
        console.error(`${file}: no longer has // @ts-nocheck; remove it from ${BASELINE_FILE}.`);
    }
    if (added.length > 0 || stale.length > 0) {
        process.exit(1);
    }
    console.log(`ts-nocheck baseline OK: ${baseline.length} files.`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
