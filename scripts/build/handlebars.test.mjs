// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it} from 'vitest';
import {buildHandlebarsBundle, PRECOMPILED_TEMPLATES} from './handlebars.mjs';

describe('buildHandlebarsBundle', () => {
    const templates = '(function() {\n  var template = Handlebars.template, templates = Handlebars.templates = Handlebars.templates || {};\n'
        + 'templates["row"] = template({"main": function() {\n    return "row";\n}});\n})();\n';
    let rootDir;

    beforeEach(() => {
        rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'handlebars-test-'));
        fs.mkdirSync(path.join(rootDir, path.dirname(PRECOMPILED_TEMPLATES)), {recursive: true});
        fs.writeFileSync(path.join(rootDir, PRECOMPILED_TEMPLATES), templates);
    });

    afterEach(() => {
        fs.rmSync(rootDir, {recursive: true, force: true});
    });

    it('buildHandlebarsBundle_givenPrecompiledTemplates_writesThemToTheVersionedBundle', () => {
        // Act
        buildHandlebarsBundle(rootDir, 'test', false);

        // Assert
        expect(fs.readFileSync(path.join(rootDir, 'public/js/handlebars-test.js'), 'utf8')).toBe(templates);
    });

    it('buildHandlebarsBundle_givenProductionFlag_minifiesTheTemplates', () => {
        // Act
        buildHandlebarsBundle(rootDir, 'test', true);

        // Assert
        const code = fs.readFileSync(path.join(rootDir, 'public/js/handlebars-test.js'), 'utf8');
        expect(code).toContain('Handlebars.templates=Handlebars.templates||{}');
        expect(code).toContain('"row"');
        expect(code).not.toContain('\n    ');
    });
});
