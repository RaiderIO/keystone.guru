// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {compareBaseline, findFilesWithPragma, parseBaseline} from './ts-nocheck-baseline.mjs';

describe('compareBaseline', () => {
    it('given the same files, returns nothing added or stale', () => {
        // Arrange
        const files = ['resources/assets/js/a.js', 'resources/assets/js/b.js'];

        // Act
        const result = compareBaseline(files, [...files].reverse());

        // Assert
        expect(result).toEqual({added: [], stale: []});
    });

    it('given a pragma in an unlisted file, returns it as added', () => {
        // Arrange
        const baseline = ['resources/assets/js/a.js'];

        // Act
        const result = compareBaseline(['resources/assets/js/a.js', 'resources/assets/js/new.js'], baseline);

        // Assert
        expect(result).toEqual({added: ['resources/assets/js/new.js'], stale: []});
    });

    it('given a listed file without the pragma, returns it as stale', () => {
        // Arrange
        const baseline = ['resources/assets/js/a.js', 'resources/assets/js/fixed.js'];

        // Act
        const result = compareBaseline(['resources/assets/js/a.js'], baseline);

        // Assert
        expect(result).toEqual({added: [], stale: ['resources/assets/js/fixed.js']});
    });
});

describe('parseBaseline', () => {
    it('given comments and blank lines, returns only the paths', () => {
        // Arrange
        const content = '# header\n\nresources/assets/js/a.js\n  resources/assets/js/b.js  \n';

        // Act
        const result = parseBaseline(content);

        // Assert
        expect(result).toEqual(['resources/assets/js/a.js', 'resources/assets/js/b.js']);
    });
});

describe('findFilesWithPragma', () => {
    it('given files with and without the pragma, returns only those with it', () => {
        // Arrange
        const rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ts-nocheck-'));
        const jsDir = path.join(rootDir, 'resources/assets/js/custom');
        fs.mkdirSync(jsDir, {recursive: true});
        fs.writeFileSync(path.join(jsDir, 'skipped.js'), '// @ts-nocheck\nclass A {}\n');
        fs.writeFileSync(path.join(jsDir, 'checked.js'), '// a comment that mentions ts-nocheck\nclass B {}\n');

        try {
            // Act
            const result = findFilesWithPragma(rootDir);

            // Assert
            expect(result).toEqual(['resources/assets/js/custom/skipped.js']);
        } finally {
            fs.rmSync(rootDir, {recursive: true, force: true});
        }
    });
});

describe('the checked-in baseline', () => {
    it('given the repository, matches the files carrying the pragma', () => {
        // Arrange
        const rootDir = path.resolve(import.meta.dirname, '..', '..');
        const baseline = parseBaseline(fs.readFileSync(path.join(rootDir, 'resources/assets/js/types/ts-nocheck-baseline.txt'), 'utf8'));

        // Act
        const result = compareBaseline(findFilesWithPragma(rootDir), baseline);

        // Assert
        expect(baseline.length).toBeGreaterThan(0);
        expect(result).toEqual({added: [], stale: []});
    });
});
