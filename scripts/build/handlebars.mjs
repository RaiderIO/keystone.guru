import {execFileSync} from 'node:child_process';
import path from 'node:path';
import {writeScriptBundle} from './concat.mjs';

export const PRECOMPILED_TEMPLATES = 'resources/assets/js/handlebars.js';

/**
 * Precompiles all .handlebars templates into resources/assets/js/handlebars.js (replaces the old
 * webpack-shell-plugin-next onBuildStart hook).
 *
 * @param {string} rootDir
 * @param {boolean} production Minify the precompiled templates (-m), matching the old build.
 */
export function precompileHandlebars(rootDir, production) {
    const args = [];
    if (production) {
        args.push('-m');
    }
    args.push('resources/assets/js/handlebars/', '-f', PRECOMPILED_TEMPLATES);

    execFileSync(path.join(rootDir, 'node_modules', '.bin', 'handlebars'), args, {
        cwd: rootDir,
        stdio: 'inherit',
    });
}

/**
 * Builds public/js/handlebars-{version}.js from the precompiled templates. It is a plain script
 * that registers every template on the window Handlebars from app.ts; the custom/ module bundle
 * cannot import it, since the file is generated and absent on a fresh checkout.
 *
 * @param {string} rootDir
 * @param {string} version
 * @param {boolean} production
 */
export function buildHandlebarsBundle(rootDir, version, production) {
    writeScriptBundle([path.join(rootDir, PRECOMPILED_TEMPLATES)], path.join(rootDir, 'public', 'js', `handlebars-${version}.js`), production);
}
