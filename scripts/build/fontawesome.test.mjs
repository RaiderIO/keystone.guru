// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import fastGlob from 'fast-glob';
import * as sass from 'sass';
import {beforeAll, describe, expect, it} from 'vitest';
import {createSassImporter} from './sass.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

const SOURCES = {
    templates:       ['resources/views/**/*.php'],
    scripts:         ['resources/assets/**/*.{js,ts,handlebars,css,scss}'],
    'PHP and data':  ['{app,bootstrap,config,database,lang,routes}/**/*.php', 'database/seeders/**/*.json'],
};

// The Swagger page does not load app.css
const IGNORED = ['**/*.test.{js,ts}', 'resources/assets/js/test/**', 'resources/assets/vendor/**', 'bootstrap/cache/**'];

/**
 * Names that code puts together from parts, by their fixed first part. The test cannot read the other part from the
 * source, so every name it can become is written out here.
 */
const COMPOSED_NAMES = {
    'fa-arrow-': ['fa-arrow-up', 'fa-arrow-down'],
};

/**
 * @param {string} source
 * @returns {string[]} Class names. A name put together from parts that is not in COMPOSED_NAMES ends in `…`.
 */
function findIconNames(source) {
    return [...source.matchAll(/(?<![\w-])fa-[a-z0-9-]*/g)].flatMap(({0: name, index}) => {
        const next = source.slice(index + name.length, index + name.length + 12);
        if (!name.endsWith('-') && !/^(?:[{$]|%[sd]|['"`]\s*[.+]\s)/.test(next)) {
            return [name];
        }

        return COMPOSED_NAMES[name] ?? [`${name}…`];
    });
}

describe('findIconNames', () => {
    it.each([
        ['<i class="fas fa-eye me-1"></i>', ['fa-eye']],
        ["$active ? 'fa-eye' : 'fa-eye-slash'", ['fa-eye', 'fa-eye-slash']],
        ['<i class="fas fa-arrow-{{ $direction }}"></i>', ['fa-arrow-up', 'fa-arrow-down']],
        ['<i class="fas fa-{{ $icon }}"></i>', ['fa-…']],
        ['`<i class="fas fa-eye${suffix}"></i>`', ['fa-eye…']],
        ["sprintf('fas fa-user%s', $suffix)", ['fa-user…']],
        ["'fa-'.$icon", ['fa-…']],
        ["'fa-star' . ($half ? '-half' : '')", ['fa-star…']],
    ])('findIconNames_given%s_returnsTheNames', (source, expected) => {
        expect(findIconNames(source)).toEqual(expected);
    });
});

describe('_fontawesome.scss', () => {
    /** @type {Set<string>} */
    let shipped;

    beforeAll(() => {
        const {css} = sass.compile(path.join(rootDir, 'resources/assets/sass/_fontawesome.scss'), {
            importers:           [createSassImporter(rootDir)],
            silenceDeprecations: ['import'],
        });

        // Sizes, spin and the like are written in the same way as an icon
        shipped = new Set([...css.matchAll(/\.(fa-[a-z0-9-]+)/g)].map(match => match[1]));
    });

    it.each(Object.keys(SOURCES))('fontawesome_givenEveryIconIn%s_shipsIt', kind => {
        const files = fastGlob.sync(SOURCES[kind], {cwd: rootDir, ignore: IGNORED});

        const used = files.flatMap(file => findIconNames(fs.readFileSync(path.join(rootDir, file), 'utf8'))
            .map(name => ({file, name})));
        const missing = used.filter(({name}) => !shipped.has(name)).map(({file, name}) => `${file}: ${name}`);

        expect(used.length).toBeGreaterThan(0);
        expect(missing, 'Add the icon to resources/assets/sass/_fontawesome.scss. A name that ends in … is put '
            + 'together from parts: write it out in full, or add it to COMPOSED_NAMES.').toEqual([]);
    });
});
