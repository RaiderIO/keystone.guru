import {describe, expect, it} from 'vitest';
import {decideRequest, isExpectedUrl, splitProblems} from './monitor.mjs';

const ORIGIN = 'http://localhost:8008';
const STUBS = [{path: '/ajax/heatmap/data', body: {run_count: 0}}];

describe('decideRequest', () => {
    it.each([
        ['a page of the site', {url: `${ORIGIN}/routes`, resourceType: 'document'}, {action: 'continue'}],
        ['an inline image', {url: 'data:image/gif;base64,R0lGODlh', resourceType: 'image'}, {action: 'continue'}],
        ['a map tile on the CDN', {url: 'https://assets.keystone.guru/tiles/1.png', resourceType: 'image'}, {action: 'image'}],
        ['a script on another host', {url: 'https://example.com/a.js', resourceType: 'script'}, {action: 'abort'}],
        ['another port on the same host', {url: 'http://localhost:9999/a.js', resourceType: 'script'}, {action: 'abort'}],
        ['a stubbed endpoint with a query', {url: `${ORIGIN}/ajax/heatmap/data?dungeonId=1`, resourceType: 'xhr'}, {action: 'stub', body: {run_count: 0}}],
        ['a stubbed path on another host', {url: 'https://example.com/ajax/heatmap/data', resourceType: 'xhr'}, {action: 'abort'}],
    ])('handles %s', (_, request, expected) => {
        expect(decideRequest(request, ORIGIN, STUBS)).toEqual(expected);
    });
});

describe('splitProblems', () => {
    const entry = {kind: 'console', pattern: /^Tooltips failed/, pages: ['npc'], reason: 'blocked host'};
    const problem = {kind: 'console', text: 'Tooltips failed to load'};

    it('allows a problem an entry matches', () => {
        expect(splitProblems([problem], [entry], 'npc')).toEqual({failures: [], allowed: [{problem, entry}]});
    });

    it.each([
        ['on another page', problem, 'spell'],
        ['of another kind', {...problem, kind: 'pageerror'}, 'npc'],
        ['with another text', {...problem, text: 'x is not defined'}, 'npc'],
    ])('fails a problem %s', (_, otherProblem, page) => {
        expect(splitProblems([otherProblem], [entry], page)).toEqual({failures: [otherProblem], allowed: []});
    });
});

describe('isExpectedUrl', () => {
    it.each([
        [`${ORIGIN}/profile`, '/profile', true],
        [`${ORIGIN}/explore/retail/dungeon/4`, '/explore/retail/dungeon', true],
        [`${ORIGIN}/admin/mapping?mapping_version=1`, '/admin/mapping?mapping_version=1', true],
        [`${ORIGIN}/`, '/', true],
        [`${ORIGIN}/login`, '/profile', false],
        [`${ORIGIN}/login`, '/', false],
        [`${ORIGIN}/profiles`, '/profile', false],
    ])('%s for %s is %s', (actualUrl, expectedPath, expected) => {
        expect(isExpectedUrl(actualUrl, expectedPath)).toBe(expected);
    });
});
