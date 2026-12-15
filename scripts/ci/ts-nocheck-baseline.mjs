#!/usr/bin/env node
/**
 * Checks that the `// @ts-nocheck` baseline only shrinks: every file under resources/assets/js
 * that carries the pragma must be listed in resources/assets/js/types/ts-nocheck-baseline.txt,
 * every listed file must still carry it, and with `--base-ref <ref>` the list may hold no path the
 * same file at that ref lacks.
 *
 * Usage: node scripts/ci/ts-nocheck-baseline.mjs [--base-ref <git ref>]
 */
import {execFileSync} from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import fg from 'fast-glob';

const PRAGMA = /^\s*\/\/\s*@ts-nocheck\b/m;

export const BASELINE_FILE = 'resources/assets/js/types/ts-nocheck-baseline.txt';

/**
 * @param {string[]} filesWithPragma Paths relative to the repository root.
 * @param {string[]} baseline Paths relative to the repository root.
 * @param {string[]|null} baseBaseline The baseline on the target branch; null when it has none yet.
 * @returns {{added: string[], stale: string[], grown: string[]}}
 */
export function compareBaseline(filesWithPragma, baseline, baseBaseline = null) {
    const listed = new Set(baseline);
    const present = new Set(filesWithPragma);
    const base = baseBaseline === null ? null : new Set(baseBaseline);

    return {
        added: [...present].filter(file => !listed.has(file)).sort(),
        stale: [...listed].filter(file => !present.has(file)).sort(),
        grown: base === null ? [] : [...listed].filter(file => !base.has(file)).sort(),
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
    return fg.sync('resources/assets/js/**/*.{js,ts}', {cwd: rootDir, ignore: ['**/node_modules/**']})
        .filter(file => PRAGMA.test(fs.readFileSync(path.join(rootDir, file), 'utf8')));
}

/**
 * @param {string} rootDir
 * @param {string} ref
 * @returns {string[]|null} Null when the file does not exist at that ref.
 */
export function readBaselineAtRef(rootDir, ref) {
    // An absent path means the ref predates the baseline; an unknown ref still throws via rev-parse
    try {
        execFileSync('git', ['cat-file', '-e', `${ref}:${BASELINE_FILE}`], {cwd: rootDir, stdio: 'ignore'});
    } catch {
        execFileSync('git', ['rev-parse', '--verify', `${ref}^{commit}`], {cwd: rootDir, stdio: 'ignore'});
        return null;
    }

    return parseBaseline(execFileSync('git', ['show', `${ref}:${BASELINE_FILE}`], {cwd: rootDir, encoding: 'utf8'}));
}

function main() {
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
    const baseRefIndex = process.argv.indexOf('--base-ref');
    const baseRef = baseRefIndex === -1 ? null : process.argv[baseRefIndex + 1];
    const baseline = parseBaseline(fs.readFileSync(path.join(rootDir, BASELINE_FILE), 'utf8'));
    const baseBaseline = baseRef === null ? null : readBaselineAtRef(rootDir, baseRef);
    const {added, stale, grown} = compareBaseline(findFilesWithPragma(rootDir), baseline, baseBaseline);

    for (const file of added) {
        console.error(`${file}: new // @ts-nocheck. The baseline may only shrink; fix the type errors instead.`);
    }
    for (const file of stale) {
        console.error(`${file}: no longer has // @ts-nocheck; remove it from ${BASELINE_FILE}.`);
    }
    for (const file of grown) {
        console.error(`${file}: added to ${BASELINE_FILE}, which ${baseRef} does not list. The baseline may only shrink.`);
    }
    if (added.length > 0 || stale.length > 0 || grown.length > 0) {
        process.exit(1);
    }
    console.log(`ts-nocheck baseline OK: ${baseline.length} files.`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
