#!/usr/bin/env node
import {execFileSync} from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {SOURCE_MAP_DIR} from './source-maps.mjs';

/**
 * Gives every mapped production bundle the debug ID by which Sentry finds its source map.
 *
 * sentry-cli works on copies in SOURCE_MAP_DIR, which is also what gets uploaded. The bundles in public/js are only
 * replaced once every copy checks out, so a failure leaves the build as it was.
 *
 * Usage: node scripts/build/inject-debug-ids.mjs <path to sentry-cli>
 *
 * @param {string} rootDir
 * @param {string} sentryCli
 * @returns {string[]} The bundles that were given a debug ID.
 */
export function injectDebugIds(rootDir, sentryCli) {
    const mapDir = path.join(rootDir, SOURCE_MAP_DIR);
    const publicDir = path.join(rootDir, 'public', 'js');
    const bundles = fs.readdirSync(mapDir).filter(file => file.endsWith('.js.map')).map(file => path.basename(file, '.map'));
    if (bundles.length === 0) {
        throw new Error(`No source maps in ${mapDir}: run the production build first`);
    }

    for (const bundle of bundles) {
        fs.copyFileSync(path.join(publicDir, bundle), path.join(mapDir, bundle));
    }

    execFileSync(sentryCli, ['sourcemaps', 'inject', mapDir], {stdio: 'inherit'});

    for (const bundle of bundles) {
        assertInjected(
            bundle,
            fs.readFileSync(path.join(publicDir, bundle), 'utf8'),
            fs.readFileSync(path.join(mapDir, bundle), 'utf8'),
            JSON.parse(fs.readFileSync(path.join(mapDir, `${bundle}.map`), 'utf8')),
        );
    }

    for (const bundle of bundles) {
        // A rename cannot leave a half-written bundle behind
        const replacement = path.join(mapDir, `${bundle}.tmp`);
        fs.copyFileSync(path.join(mapDir, bundle), replacement);
        fs.renameSync(replacement, path.join(publicDir, bundle));
    }

    return bundles;
}

/**
 * @param {string} bundle
 * @param {string} original
 * @param {string} injected
 * @param {{debugId?: string, debug_id?: string}} map
 */
function assertInjected(bundle, original, injected, map) {
    if (!injected.includes(original)) {
        throw new Error(`${bundle}: sentry-cli changed more than it added`);
    }

    const debugId = injected.match(/^\/\/# debugId=([0-9a-f-]{36})$/m)?.[1];
    if (debugId === undefined || debugId !== (map.debugId ?? map.debug_id)) {
        throw new Error(`${bundle}: the bundle and its source map do not carry the same debug ID`);
    }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
    console.log(`Injected debug IDs into ${injectDebugIds(rootDir, path.resolve(process.argv[2])).join(', ')}`);
}
